<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class StoreTimezone
{
    public const JAKARTA = 'Asia/Jakarta';

    public const MAKASSAR = 'Asia/Makassar';

    public const JAYAPURA = 'Asia/Jayapura';

    /** @return list<string> */
    public static function identifiers(): array
    {
        return array_keys(self::labels());
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::JAKARTA => 'WIB — Jakarta (UTC+07:00)',
            self::MAKASSAR => 'WITA — Makassar (UTC+08:00)',
            self::JAYAPURA => 'WIT — Jayapura (UTC+09:00)',
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        $options = [];
        foreach (self::labels() as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return $options;
    }

    /**
     * Map a browser IANA timezone onto WIB, WITA, or WIT.
     * An unrecognized zone is left unmatched so registration does not assume Jakarta.
     */
    public static function matchClient(?string $timezone): ?string
    {
        $timezone = trim((string) $timezone);
        if (in_array($timezone, self::identifiers(), true)) {
            return $timezone;
        }
        if ($timezone === '' || ! in_array($timezone, timezone_identifiers_list(), true)) {
            return null;
        }

        return match (Carbon::now($timezone)->offsetMinutes) {
            420 => self::JAKARTA,
            480 => self::MAKASSAR,
            540 => self::JAYAPURA,
            default => null,
        };
    }

    /** Short Indonesian zone label for printed documents, e.g. `WIB`. */
    public static function abbreviation(int $offsetMinutes): string
    {
        return match ($offsetMinutes) {
            420 => 'WIB',
            480 => 'WITA',
            540 => 'WIT',
            default => sprintf('UTC%s%02d:%02d', $offsetMinutes < 0 ? '-' : '+', intdiv(abs($offsetMinutes), 60), abs($offsetMinutes) % 60),
        };
    }

    public static function offsetMinutes(string $timezone): int
    {
        $matched = self::matchClient($timezone);
        if ($matched === null) {
            throw new \InvalidArgumentException('Zona waktu tidak didukung.');
        }

        return Carbon::now($matched)->offsetMinutes;
    }
}
