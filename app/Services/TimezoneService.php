<?php

namespace App\Services;

use App\Models\Location;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\Session;

class TimezoneService
{
    /**
     * Offset in minutes for a location, falling back to the current business offset.
     */
    public function getLocationTimeoffset(Location|int|null $location = null): int
    {
        if (is_int($location)) {
            $location = Location::query()->findOrFail($location);
        }

        return $location?->timezone_offset ?? (int) $this->getCurrentBusinessTimeoffset();
    }

    /**
     * Convert UTC datetime to local time using offset in minutes.
     */
    public function convertToLocalTime(string|\DateTimeInterface $utcDateTime, ?int $offsetMinutes = null, string $format = 'Y-m-d H:i:s'): string
    {
        $utcString = $utcDateTime instanceof \DateTimeInterface
            ? Carbon::parse($utcDateTime)->utc()->format('Y-m-d H:i:s')
            : $utcDateTime;

        $carbon = Carbon::parse($utcString, 'UTC');

        if ($offsetMinutes !== null) {
            $carbon->addMinutes($offsetMinutes);
        }

        return $carbon->format($format);
    }

    /**
     * Convert a local calendar day (in the display offset) to an inclusive UTC range.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function localDayToUtcRange(string $localDate): array
    {
        $offset = $this->getCurrentBusinessTimeoffset() ?? 0;
        $start = Carbon::parse($localDate.' 00:00:00', 'UTC')->subMinutes($offset);
        $end = Carbon::parse($localDate.' 23:59:59.999999', 'UTC')->subMinutes($offset);

        return [$start, $end];
    }

    /**
     * Display offset in minutes. Session override matches Aturya; default is UTC+7.
     */
    public function getCurrentBusinessTimeoffset(): ?int
    {
        $sessionOffset = Session::get('business_timezone_offset');

        if ($sessionOffset !== null) {
            return (int) $sessionOffset;
        }

        $location = app(TenantContext::class)->location();
        if ($location instanceof Location) {
            return (int) $location->timezone_offset;
        }

        return (int) config('pos.display_timezone_offset', 420);
    }
}
