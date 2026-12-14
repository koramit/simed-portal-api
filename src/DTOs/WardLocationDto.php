<?php

namespace Koramit\SiMEDPortalAPI\DTOs;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Koramit\SiMEDPortalAPI\Support\PortalDate;

/**
 * A ward an admission stayed on. The hospital keeps two ward masters with no
 * shared key: WS numbers a ward (`124`), eHIS codes it (`WD0507`), and the two
 * name it differently too. Each source fills only its own field, so the codes
 * of the two masters are never mixed:
 *
 * - `ws_number`: the WS ward number, from `fromWS()` only.
 * - `ehis_code`: the eHIS location code, from `fromDSL()` only.
 */
readonly class WardLocationDto
{
    public function __construct(
        public string $ward_name,
        public ?int $ws_number = null,
        public ?string $ehis_code = null,
        public ?string $ward_name_short = null,
        public ?string $bed = null,
        public ?string $room = null,
        public ?Carbon $start = null,
        public ?Carbon $end = null,
    ) {}

    /**
     * The ward of a WS admission: its current name, even for an admission
     * made before the ward was renamed. WS sends no bed, room or period.
     */
    public static function fromWS(array $data): static
    {
        return new static(
            ward_name: $data['ward_name'],
            ws_number: (int) $data['ward_number'],
            ward_name_short: $data['ward_name_short'] ?? null,
        );
    }

    /**
     * One FHIR location entry, `Location/<bed>-<room>-<ward>` or `Location/<ward>`.
     */
    public static function fromDSL(array $data): static
    {
        $codes = explode('-', str_replace('Location/', '', $data['location']['reference']));
        if (count($codes) === 1) {
            $bed = null;
            $room = null;
            $ehisCode = $codes[0];
            $wardName = $data['location']['display'];
        } else {
            $bed = $codes[0];
            $room = $codes[1];
            $ehisCode = $codes[2];
            $wardNames = explode('-', $data['location']['display']);
            $wardName = count($wardNames) > 3
                ? "$wardNames[2]-$wardNames[3]"
                : $wardNames[2];
        }

        return new static(
            ward_name: Str::replaceFirst('หอผู้ป่วย', '', $wardName),
            ehis_code: $ehisCode,
            bed: $bed,
            room: $room,
            start: PortalDate::utc($data['period']['start']),
            end: PortalDate::utc($data['period']['end'] ?? null),
        );
    }
}
