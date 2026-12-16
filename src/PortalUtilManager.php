<?php

namespace Koramit\SiMEDPortalAPI;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Koramit\SiMEDPortalAPI\DTOs\AdmissionDto;
use Koramit\SiMEDPortalAPI\DTOs\AdmissionSummaryDto;
use Koramit\SiMEDPortalAPI\DTOs\AdmissionWardSummaryDto;
use Koramit\SiMEDPortalAPI\DTOs\ADUserDto;
use Koramit\SiMEDPortalAPI\DTOs\LatestEncountersDto;
use Koramit\SiMEDPortalAPI\DTOs\PatientDto;
use Koramit\SiMEDPortalAPI\DTOs\PortalResultDto;
use Koramit\SiMEDPortalAPI\DTOs\ResponseDto;
use Koramit\SiMEDPortalAPI\DTOs\VisitBundleDto;
use Koramit\SiMEDPortalAPI\DTOs\VisitDto;
use Koramit\SiMEDPortalAPI\Utils\LatestEncounters;
use Koramit\SiMEDPortalAPI\Utils\VisitBundle;

/**
 * Typed surface for host apps (behind the SiMEDPortalUtil facade).
 * The *API classes stay low-level and keep returning ResponseDto for older apps.
 * `$withSensitiveData` defaults to true, like the *API classes (see PatientAPI).
 */
class PortalUtilManager
{
    public function getPatientLatestEncounters(string|int $hn): LatestEncountersDto
    {
        return app(LatestEncounters::class)($hn);
    }

    /**
     * The patient's latest OPD or ER visit, active or finished, with its clinic encounters:
     * the visit half of getPatientLatestEncounters() in a single call.
     *
     * @return PortalResultDto<VisitDto>
     */
    public function getPatientLatestVisit(string|int $hn): PortalResultDto
    {
        return $this->toVisitResult('en', (new EncounterAPI)->getEncounter(request: [
            'subject' => 'HN'.$hn,
            'class' => 'AMB',
            '_maxresults' => 1,
            '_sort' => '-date',
        ]));
    }

    /**
     * A "found" visit without the fields VisitDto requires is a Portal-side failure, not a visit:
     * building the DTO would throw in the host app. Report it as ok: false, logging only the field
     * names. A found bundle without any entry counts as not found.
     *
     * @return PortalResultDto<VisitDto>
     */
    protected function toVisitResult(string $route, ResponseDto $response): PortalResultDto
    {
        if ($response->ok && $response->found) {
            $entries = $response->data['response']['entry'] ?? [];

            if ($entries === []) {
                return new PortalResultDto(true, false, $response->message);
            }

            if (($missing = $this->missingVisitFields($entries)) !== []) {
                Log::notice($route.'@portal found a visit without '.implode(', ', $missing));

                return new PortalResultDto(false, false, config('simed-portal.service_failed_message'));
            }
        }

        return $this->toResult($response, fn (array $data) => VisitDto::fromFHIRBundle($data));
    }

    /**
     * The fields VisitDto::fromFHIRBundle() cannot do without that are missing, null or empty.
     * Those of a clinic encounter are prefixed with `items.`.
     *
     * @param  array<int, array>  $entries
     * @return list<string>
     */
    protected function missingVisitFields(array $entries): array
    {
        [$items, $parents] = collect($entries)->partition(fn (array $entry) => isset($entry['resource']['partOf']));

        if ($parents->isEmpty()) {
            return ['a parent visit'];
        }

        $itemPaths = ['items.id' => 'id', 'items.start' => 'period.start', 'items.status' => 'status'];
        $visitPaths = [
            'vn' => 'id',
            'hn' => 'subject.identifier.value',
            'patient_name' => 'subject.display',
            'start' => 'period.start',
            'status' => 'status',
        ];
        $missingIn = fn (array $entry, array $paths): array => array_keys(
            array_filter($paths, fn (string $path) => in_array(data_get($entry, 'resource.'.$path), [null, ''], true))
        );

        return $items
            ->flatMap(fn (array $item) => $missingIn($item, $itemPaths))
            ->prepend($missingIn($parents->first(), $visitPaths))
            ->flatten()
            ->unique()
            ->values()
            ->all();
    }

    public function getVisitBundle(string|int $vn): VisitBundleDto
    {
        return app(VisitBundle::class)($vn);
    }

    /** @return PortalResultDto<PatientDto> */
    public function getPatientWS(string|int $hn, bool $withSensitiveData = true): PortalResultDto
    {
        return $this->toPatientResult('pt', (new PatientAPI)->getPatientWS($hn, $withSensitiveData));
    }

    /** @return PortalResultDto<PatientDto> */
    public function getPatientDSL(string $keyValue, string $keyName = 'hn', bool $withSensitiveData = true): PortalResultDto
    {
        return $this->toPatientResult('dsl/pt', (new PatientAPI)->getPatientDSL($keyValue, $keyName, raw: false, withSensitiveData: $withSensitiveData));
    }

    /**
     * A "found" patient without the fields PatientDto requires is a Portal-side failure, not a
     * patient: building the DTO would throw a TypeError in the host app. Report it as ok: false,
     * logging only the missing field names.
     *
     * @return PortalResultDto<PatientDto>
     */
    protected function toPatientResult(string $route, ResponseDto $response): PortalResultDto
    {
        if ($response->ok && $response->found && ($missing = PatientDto::missingFields($response->data)) !== []) {
            Log::notice($route.'@portal found a patient without '.implode(', ', $missing));

            return new PortalResultDto(false, false, config('simed-portal.service_failed_message'));
        }

        return $this->toResult($response, fn (array $data) => PatientDto::fromDSL($data));
    }

    /** @return PortalResultDto<ADUserDto> */
    public function getUser(string|int $id): PortalResultDto
    {
        return $this->toADUserResult('user', (new ADUserAPI)->getUser($id));
    }

    /**
     * Host apps must validate `login` / `password` first: a Portal 422 throws ValidationException.
     *
     * @return PortalResultDto<ADUserDto>
     */
    public function authenticate(string $login, string $password): PortalResultDto
    {
        return $this->toADUserResult('authenticate', (new ADUserAPI)->authenticate($login, $password));
    }

    /**
     * A "found" AD user without the fields ADUserDto requires is a Portal-side failure, not a user:
     * when AD fails and the Portal's ALT fallback answers 400, the Portal still reports found: true
     * with no org_id. Report it as ok: false, logging only the missing field names.
     *
     * @return PortalResultDto<ADUserDto>
     */
    protected function toADUserResult(string $route, ResponseDto $response): PortalResultDto
    {
        if ($response->ok && $response->found && ($missing = ADUserDto::missingFields($response->data)) !== []) {
            Log::notice($route.'@portal found a user without '.implode(', ', $missing));

            return new PortalResultDto(false, false, config('simed-portal.service_failed_message'));
        }

        return $this->toResult($response, fn (array $data) => ADUserDto::fromPortal($data));
    }

    /** @return PortalResultDto<AdmissionDto> */
    public function getAdmissionWS(string|int $an, bool $withSensitiveData = true): PortalResultDto
    {
        return $this->toAdmissionWSResult('adm', (new AdmissionAPI)->getAdmissionWS($an, $withSensitiveData));
    }

    /**
     * The patient's latest admission, active or discharged.
     *
     * @return PortalResultDto<AdmissionDto>
     */
    public function getPatientLatestAdmissionWS(string|int $hn, bool $withSensitiveData = true): PortalResultDto
    {
        return $this->toAdmissionWSResult('pt/adm/lst', (new AdmissionAPI)->getPatientLatestAdmissionWS($hn, $withSensitiveData));
    }

    /**
     * A "found" WS admission without the fields AdmissionDto requires is a Portal-side failure,
     * not an admission: building the DTO would throw a TypeError in the host app. Report it as
     * ok: false, logging only the field names.
     *
     * @return PortalResultDto<AdmissionDto>
     */
    protected function toAdmissionWSResult(string $route, ResponseDto $response): PortalResultDto
    {
        if ($response->ok && $response->found && ($invalid = AdmissionDto::invalidWSFields($response->data)) !== []) {
            Log::notice($route.'@portal found an admission without valid '.implode(', ', $invalid));

            return new PortalResultDto(false, false, config('simed-portal.service_failed_message'));
        }

        return $this->toResult($response, fn (array $data) => AdmissionDto::fromWS($data));
    }

    /** @return PortalResultDto<AdmissionDto> */
    public function getAdmissionDSL(string|int $an): PortalResultDto
    {
        return $this->toResult(
            (new AdmissionAPI)->getAdmissionDSL($an),
            fn (array $data) => AdmissionDto::fromDSL($data),
        );
    }

    /** @return PortalResultDto<Collection<int, AdmissionSummaryDto>> */
    public function getWardActiveAdmissions(string|int $wardNumber): PortalResultDto
    {
        return $this->toListResult(
            (new AdmissionWardAPI)->getActiveAdmissions($wardNumber),
            fn (array $data) => AdmissionSummaryDto::fromPortal($data),
        );
    }

    /** @return PortalResultDto<Collection<int, AdmissionWardSummaryDto>> */
    public function getActiveAdmissionWards(): PortalResultDto
    {
        return $this->toListResult(
            (new AdmissionWardAPI)->getActiveAdmissions(),
            fn (array $data) => AdmissionWardSummaryDto::fromPortal($data),
        );
    }

    /**
     * Admissions of one ward discharged between the dates (`$endDate` defaults to the day after `$beginDate`).
     *
     * @return PortalResultDto<Collection<int, AdmissionSummaryDto>>
     */
    public function getDischargedAdmissions(string|int $wardNumber, string $beginDate, ?string $endDate = null): PortalResultDto
    {
        return $this->toListResult(
            (new AdmissionWardAPI)->getDischargeAdmissions($beginDate, $endDate, $wardNumber),
            fn (array $data) => AdmissionSummaryDto::fromPortal($data),
        );
    }

    /**
     * Wards with discharges between the dates, with their counts.
     *
     * @return PortalResultDto<Collection<int, AdmissionWardSummaryDto>>
     */
    public function getDischargedAdmissionWards(string $beginDate, ?string $endDate = null): PortalResultDto
    {
        return $this->toListResult(
            (new AdmissionWardAPI)->getDischargeAdmissions($beginDate, $endDate),
            fn (array $data) => AdmissionWardSummaryDto::fromPortal($data),
        );
    }

    protected function toResult(ResponseDto $response, callable $map): PortalResultDto
    {
        if (! $response->ok || ! $response->found) {
            return new PortalResultDto($response->ok, false, $response->message);
        }

        return new PortalResultDto(true, true, $response->message, $map($response->data));
    }

    /** The ward list routes (w/adm, adm/dc) return their rows under `admissions`. */
    protected function toListResult(ResponseDto $response, callable $map): PortalResultDto
    {
        return $this->toResult(
            $response,
            fn (array $data) => collect($data['admissions'] ?? [])->map($map)->values(),
        );
    }
}
