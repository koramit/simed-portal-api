<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Koramit\SiMEDPortalAPI\DTOs\AdmissionDto;
use Koramit\SiMEDPortalAPI\DTOs\AdmissionSummaryDto;
use Koramit\SiMEDPortalAPI\DTOs\AdmissionWardSummaryDto;
use Koramit\SiMEDPortalAPI\DTOs\ADUserDto;
use Koramit\SiMEDPortalAPI\DTOs\PatientDto;
use Koramit\SiMEDPortalAPI\DTOs\VisitDto;
use Koramit\SiMEDPortalAPI\Facades\SiMEDPortalUtil;

function ipdSearch(): array
{
    return ['ok' => true, 'found' => true, 'response' => ['entry' => [['resource' => portalFixture('dsl-admission')['response']]]]];
}

it('returns typed single results', function (string $method, array $args, string $route, string $fixture, string $dto) {
    Http::fake(["*/$route" => Http::response(portalFixture($fixture))]);

    $result = SiMEDPortalUtil::$method(...$args);

    expect($result)->ok->toBeTrue()->found->toBeTrue()->data->toBeInstanceOf($dto);
})->with([
    'patient WS' => ['getPatientWS', [99], 'pt/sd', 'patient-ws', PatientDto::class],
    'patient DSL' => ['getPatientDSL', ['99'], 'dsl/pt/sd', 'patient-dsl', PatientDto::class],
    'user' => ['getUser', ['tester.sys'], 'user', 'user-lookup', ADUserDto::class],
    'authenticate' => ['authenticate', ['tester.sys', 'secret'], 'authenticate', 'user-authenticated', ADUserDto::class],
    'admission WS' => ['getAdmissionWS', [2], 'adm/sd', 'ws-admission', AdmissionDto::class],
    'latest admission WS' => ['getPatientLatestAdmissionWS', [99], 'pt/adm/lst/sd', 'ws-admission', AdmissionDto::class],
    'admission DSL' => ['getAdmissionDSL', [1], 'en', 'dsl-admission', AdmissionDto::class],
]);

it('returns ward lists from the `admissions` key', function (string $method, array $args, string $fixture, string $dto, int $count, array $payload) {
    Http::fake(['*' => Http::response(portalFixture($fixture))]);

    $result = SiMEDPortalUtil::$method(...$args);

    expect($result)->ok->toBeTrue()->found->toBeTrue()
        ->and($result->data)->toHaveCount($count)
        ->each->toBeInstanceOf($dto);
    Http::assertSent(fn (Request $r) => $r->data() === $payload);
})->with([
    'active admissions of a ward' => ['getWardActiveAdmissions', [12], 'ward-admissions', AdmissionSummaryDto::class, 2, ['number' => '12']],
    'wards with active admissions' => ['getActiveAdmissionWards', [], 'wards', AdmissionWardSummaryDto::class, 2, ['number' => null]],
    'discharges of a ward' => ['getDischargedAdmissions', [12, '2026-11-17'], 'ward-discharges', AdmissionSummaryDto::class, 1,
        ['begin_date' => '2026-11-17', 'end_date' => null, 'number' => '12']],
    'wards with discharges' => ['getDischargedAdmissionWards', ['2026-11-17', '2026-11-18'], 'wards', AdmissionWardSummaryDto::class, 2,
        ['begin_date' => '2026-11-17', 'end_date' => '2026-11-18', 'number' => null]],
]);

it('reports not found and failures without data', function (array $body, int $status, bool $ok) {
    Http::fake(['*' => Http::response($body, $status)]);

    expect(SiMEDPortalUtil::getPatientWS(99))->ok->toBe($ok)->found->toBeFalse()->data->toBeNull()
        ->and(SiMEDPortalUtil::getWardActiveAdmissions(12))->ok->toBe($ok)->found->toBeFalse()->data->toBeNull();
})->with([
    'not found' => [['ok' => true, 'found' => false], 200, true],
    'Portal error' => [['ok' => false, 'found' => false], 500, false],
]);

it('reports a found AD user without required fields as a failure', function () {
    // The Portal's ALT fallback answering 400: found, but no org_id.
    Http::fake(['*' => Http::response(['ok' => true, 'found' => true, 'login' => 'tester.sys', 'full_name' => 'x', 'password_expires_in_days' => 0])]);

    expect(SiMEDPortalUtil::authenticate('tester.sys', 'secret'))
        ->ok->toBeFalse()
        ->found->toBeFalse()
        ->data->toBeNull()
        ->message->toBe(config('simed-portal.service_failed_message'));
});

it('reports a found patient without required fields as a failure', function (string $method, string $field) {
    $body = portalFixture('patient-ws');
    $body[$field] = null;
    Http::fake(['*' => Http::response($body)]);

    expect(SiMEDPortalUtil::$method('99'))
        ->ok->toBeFalse()
        ->found->toBeFalse()
        ->data->toBeNull()
        ->message->toBe(config('simed-portal.service_failed_message'));
})->with(['getPatientWS', 'getPatientDSL'])->with(['first_name', 'gender']);

it('reports a found WS admission without required fields as a failure', function (string $method, string $field) {
    Log::spy();
    $body = portalFixture('ws-admission');
    $body[$field] = null;
    Http::fake(['*' => Http::response($body)]);

    expect(SiMEDPortalUtil::$method('99'))
        ->ok->toBeFalse()
        ->found->toBeFalse()
        ->data->toBeNull()
        ->message->toBe(config('simed-portal.service_failed_message'));
    Log::shouldHaveReceived('notice')->withArgs(fn (string $message) => str_ends_with($message, 'found an admission without valid '.$field));
})->with(['getAdmissionWS', 'getPatientLatestAdmissionWS'])->with(['admitted_at', 'ward_number']);

it('builds a patient whose optional fields are missing', function () {
    $body = array_intersect_key(portalFixture('patient-ws'), array_flip(['ok', 'found', ...PatientDto::REQUIRED_FIELDS]));
    Http::fake(['*' => Http::response($body)]);

    expect(SiMEDPortalUtil::getPatientWS(99)->data)
        ->toBeInstanceOf(PatientDto::class)
        ->dob->toBeNull()
        ->tel_no->toBeNull();
});

it('gets a visit bundle by VN', function () {
    Http::fake(['*/en' => Http::response(portalFixture('visit-bundle'))]);

    $bundle = SiMEDPortalUtil::getVisitBundle('VN0000001');

    expect($bundle)->ok->toBeTrue()->found->toBeTrue()->visit->toBeInstanceOf(VisitDto::class)
        ->and($bundle->visit->getDurationInMinutes())->toBe(221);
    Http::assertSent(fn (Request $r) => $r['request']['identifier'] === 'http://si.mahidol.ac.th/mrs/out_patient_visit/vn|VN0000001');
});

it('gets the latest visit of a patient in one call', function (string $fixture, string $vn, bool $active, int $items) {
    Http::fake(['*/en' => Http::response(portalFixture($fixture))]);

    $result = SiMEDPortalUtil::getPatientLatestVisit('00000099');

    expect($result)->ok->toBeTrue()->found->toBeTrue()
        ->and($result->data)->toBeInstanceOf(VisitDto::class)
        ->vn->toBe($vn)
        ->hn->toBe('00000099')
        ->active->toBe($active)
        ->items->toHaveCount($items);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r) => $r->data() === ['request' => [
        'subject' => 'HN00000099', 'class' => 'AMB', '_maxresults' => 1, '_sort' => '-date',
    ]]);
})->with([
    'finished' => ['visit-bundle', 'VN0000001', false, 3],
    'active' => ['visit-bundle-active', 'VN0000002', true, 1],
]);

it('gets a latest visit that has no clinic encounter yet', function () {
    $body = portalFixture('visit-bundle-active');
    array_splice($body['response']['entry'], 1);
    Http::fake(['*/en' => Http::response($body)]);

    expect(SiMEDPortalUtil::getPatientLatestVisit('99'))
        ->ok->toBeTrue()
        ->found->toBeTrue()
        ->data->items->toBeEmpty();
});

it('reports no latest visit, or a failed search, without data', function (array $body, int $status, bool $ok) {
    Http::fake(['*/en' => Http::response($body, $status)]);

    expect(SiMEDPortalUtil::getPatientLatestVisit('99'))->ok->toBe($ok)->found->toBeFalse()->data->toBeNull();
})->with([
    'not found' => [['ok' => true, 'found' => false], 200, true],
    'found, but an empty bundle' => [['ok' => true, 'found' => true, 'response' => ['entry' => []]], 200, true],
    'Portal error' => [['ok' => false, 'found' => false], 500, false],
]);

it('reports a found visit without required fields as a failure', function (int $entry, string $path, ?string $value, string $field) {
    Log::spy();
    $body = portalFixture('visit-bundle');
    data_set($body, "response.entry.$entry.resource.$path", $value);
    Http::fake(['*/en' => Http::response($body)]);

    expect(SiMEDPortalUtil::getPatientLatestVisit('99'))
        ->ok->toBeFalse()
        ->found->toBeFalse()
        ->data->toBeNull()
        ->message->toBe(config('simed-portal.service_failed_message'));
    Log::shouldHaveReceived('notice')->once()->with('en@portal found a visit without '.$field);
})->with([
    'VN' => [0, 'id', null, 'vn'],
    'HN' => [0, 'subject.identifier.value', null, 'hn'],
    'empty HN' => [0, 'subject.identifier.value', '', 'hn'],
    'patient name' => [0, 'subject.display', null, 'patient_name'],
    'start' => [0, 'period.start', null, 'start'],
    'status' => [0, 'status', null, 'status'],
    'clinic encounter id' => [2, 'id', null, 'items.id'],
    'clinic encounter start' => [2, 'period.start', null, 'items.start'],
    'clinic encounter status' => [2, 'status', null, 'items.status'],
]);

it('names every missing field of a found visit once', function () {
    Log::spy();
    $body = portalFixture('visit-bundle');
    unset($body['response']['entry'][0]['resource']['subject']);
    unset($body['response']['entry'][1]['resource']['status'], $body['response']['entry'][2]['resource']['status']);
    Http::fake(['*/en' => Http::response($body)]);

    expect(SiMEDPortalUtil::getPatientLatestVisit('99')->ok)->toBeFalse();
    Log::shouldHaveReceived('notice')->once()->with('en@portal found a visit without hn, patient_name, items.status');
});

it('reports clinic encounters without their visit as a failure', function () {
    Log::spy();
    $body = portalFixture('visit-bundle');
    array_shift($body['response']['entry']);
    Http::fake(['*/en' => Http::response($body)]);

    expect(SiMEDPortalUtil::getPatientLatestVisit('99'))->ok->toBeFalse()->found->toBeFalse()->data->toBeNull();
    Log::shouldHaveReceived('notice')->once()->with('en@portal found a visit without a parent visit');
});

it('gets the latest admission and visit together', function () {
    Http::fake(['*/en' => fn (Request $r) => Http::response(
        $r['request']['class'] === 'IMP' ? ipdSearch() : portalFixture('visit-bundle')
    )]);

    $latest = SiMEDPortalUtil::getPatientLatestEncounters(99);

    expect($latest)->ok->toBeTrue()
        ->and($latest->admission->an)->toBe(1)
        ->and($latest->visit->vn)->toBe('VN0000001');
    Http::assertSent(fn (Request $r) => $r['request']['subject'] === 'HN99' && $r['request']['_maxresults'] === 1);
});

it('keeps the half that succeeded when one latest-encounter search fails', function () {
    Http::fake(['*/en' => fn (Request $r) => $r['request']['class'] === 'IMP'
        ? Http::response(ipdSearch())
        : Http::response(['ok' => false, 'found' => false], 500)]);

    $latest = SiMEDPortalUtil::getPatientLatestEncounters(99);

    expect($latest)->ok->toBeFalse()->visit->toBeNull()
        ->message->toBe(config('simed-portal.service_failed_message'))
        ->and($latest->admission->an)->toBe(1);
});
