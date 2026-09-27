<?php

namespace App\Support;

final class LocationOpeningHours
{
    /** @return list<array{day: int, is_open: bool, segments: list<array{start: string, end: string}>}> */
    public static function defaults(): array
    {
        $hours = [];
        for ($day = 1; $day <= 7; $day++) {
            $hours[] = [
                'day' => $day,
                'is_open' => true,
                'segments' => [
                    ['start' => '08:00', 'end' => '21:00'],
                ],
            ];
        }

        return $hours;
    }

    public static function message(mixed $value): ?string
    {
        $value = self::coerce($value);
        if (! is_array($value) || count($value) !== 7) {
            return 'Jam operasional harus diisi untuk tujuh hari.';
        }

        $days = [];
        foreach ($value as $row) {
            if (! is_array($row)) {
                return 'Jam operasional tidak valid.';
            }
            $day = $row['day'] ?? null;
            if (! is_numeric($day) || (int) $day < 1 || (int) $day > 7) {
                return 'Hari pada jam operasional tidak valid.';
            }
            $days[] = (int) $day;
            $isOpen = filter_var($row['is_open'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $segments = $row['segments'] ?? [];
            if (! is_array($segments)) {
                return 'Jam operasional tidak valid.';
            }
            if (! $isOpen) {
                continue;
            }
            if ($segments === []) {
                return 'Isi minimal satu rentang jam, atau tandai hari itu tutup.';
            }
            if (count($segments) > 2) {
                return 'Setiap hari paling banyak dua rentang jam.';
            }

            $parsed = [];
            foreach ($segments as $segment) {
                if (! is_array($segment)) {
                    return 'Jam operasional tidak valid.';
                }
                $start = (string) ($segment['start'] ?? '');
                $end = (string) ($segment['end'] ?? '');
                if (! self::isTime($start) || ! self::isTime($end)) {
                    return 'Setiap rentang butuh jam mulai dan jam selesai.';
                }
                $startMinutes = self::minutes($start);
                $endMinutes = self::minutes($end);
                if ($endMinutes <= $startMinutes) {
                    return 'Jam selesai harus setelah jam mulai.';
                }
                $parsed[] = [$startMinutes, $endMinutes];
            }
            usort($parsed, fn (array $left, array $right): int => $left[0] <=> $right[0]);
            for ($index = 1, $count = count($parsed); $index < $count; $index++) {
                if ($parsed[$index][0] - $parsed[$index - 1][1] < 5) {
                    return 'Rentang jam harus berjarak minimal 5 menit.';
                }
            }
        }

        if (count(array_unique($days)) !== 7) {
            return 'Setiap hari hanya boleh satu jadwal.';
        }

        return null;
    }

    /**
     * @return list<array{day: int, is_open: bool, segments: list<array{start: string, end: string}>}>
     */
    public static function normalize(mixed $value): array
    {
        $value = self::coerce($value);
        if (self::message($value) !== null) {
            return self::defaults();
        }

        $hours = [];
        foreach ($value as $row) {
            $isOpen = filter_var($row['is_open'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $segments = [];
            foreach ($row['segments'] ?? [] as $segment) {
                if (! is_array($segment)) {
                    continue;
                }
                $start = (string) ($segment['start'] ?? '');
                $end = (string) ($segment['end'] ?? '');
                if (! self::isTime($start) || ! self::isTime($end) || self::minutes($end) <= self::minutes($start)) {
                    continue;
                }
                $segments[] = [
                    'start' => self::snap($start),
                    'end' => self::snap($end),
                ];
            }
            usort($segments, fn (array $left, array $right): int => $left['start'] <=> $right['start']);

            $hours[] = [
                'day' => (int) $row['day'],
                'is_open' => $isOpen && $segments !== [],
                'segments' => $segments,
            ];
        }
        usort($hours, fn (array $left, array $right): int => $left['day'] <=> $right['day']);

        return $hours;
    }

    private static function coerce(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        return array_map(function (mixed $row): mixed {
            if (! is_array($row) || isset($row['segments']) || ! isset($row['opens_at'], $row['closes_at'])) {
                return $row;
            }
            $isOpen = filter_var($row['is_open'] ?? false, FILTER_VALIDATE_BOOLEAN);

            return [
                'day' => $row['day'] ?? null,
                'is_open' => $isOpen,
                'segments' => $isOpen ? [[
                    'start' => $row['opens_at'],
                    'end' => $row['closes_at'],
                ]] : [],
            ];
        }, $value);
    }

    private static function isTime(string $value): bool
    {
        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }

    private static function minutes(string $value): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $value));

        return ($hour * 60) + $minute;
    }

    private static function snap(string $value): string
    {
        $snapped = (int) (round(self::minutes($value) / 5) * 5);
        $snapped = min((23 * 60) + 55, max(0, $snapped));

        return sprintf('%02d:%02d', intdiv($snapped, 60), $snapped % 60);
    }
}
