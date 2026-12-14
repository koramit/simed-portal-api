<?php

namespace Koramit\SiMEDPortalAPI\DTOs;

use Illuminate\Support\Carbon;
use Koramit\SiMEDPortalAPI\Support\PortalDate;

readonly class PatientDto
{
    public function __construct(
        public bool $alive,
        public ?Carbon $date_death,
        public int $hn,
        public string $patient_name,
        public string $title,
        public string $first_name,
        public ?string $middle_name,
        public string $last_name,
        public ?string $document_id,
        public ?Carbon $dob,
        public string $gender,
        public ?string $race,
        public ?string $nation,
        public ?string $tel_no,
        public ?string $spouse,
        public ?string $address,
        public ?string $subdistrict,
        public ?string $district,
        public ?string $postcode,
        public ?string $province,
        public ?string $insurance_name,
        public ?string $marital_status,
        public ?string $alternative_contact,
        public array $photo = [],
    ) {}

    /** Fields fromDSL() cannot build the DTO without. */
    public const REQUIRED_FIELDS = ['alive', 'hn', 'patient_name', 'title', 'first_name', 'last_name', 'gender'];

    /**
     * The required fields that are missing or null in a Portal payload.
     *
     * @return list<string>
     */
    public static function missingFields(array $data): array
    {
        return array_values(array_filter(self::REQUIRED_FIELDS, fn (string $field) => ! isset($data[$field])));
    }

    public static function fromDSL(array $data): static
    {
        return new static(
            $data['alive'],
            PortalDate::date($data['date_death'] ?? null),
            $data['hn'],
            $data['patient_name'],
            $data['title'],
            $data['first_name'],
            $data['middle_name'] ?? null,
            $data['last_name'],
            $data['document_id'] ?? null,
            PortalDate::date($data['dob'] ?? null),
            $data['gender'],
            $data['race'] ?? null,
            $data['nation'] ?? null,
            $data['tel_no'] ?? null,
            $data['spouse'] ?? null,
            $data['address'] ?? null,
            $data['subdistrict'] ?? null,
            $data['district'] ?? null,
            $data['postcode'] ?? null,
            $data['province'] ?? null,
            $data['insurance_name'] ?? null,
            $data['marital_status'] ?? null,
            $data['alternative_contact'] ?? null,
            $data['photo'] ?? [],
        );
    }

    /** WS and DSL patients have the same shape. */
    public static function fromWS(array $data): static
    {
        return static::fromDSL($data);
    }
}
