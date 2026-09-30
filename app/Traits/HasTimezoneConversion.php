<?php

namespace App\Traits;

use App\Facades\Timezone;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

trait HasTimezoneConversion
{
    /**
     * Convert UTC datetime to local time (business timezone).
     */
    public static function convertToLocalTime(string|\DateTimeInterface $utcDateTime, ?int $businessTimeoffset = null, string $format = 'Y-m-d H:i:s'): string
    {
        return Timezone::convertToLocalTime($utcDateTime, $businessTimeoffset, $format);
    }

    /**
     * Offset in minutes for this model. PrimaPOS has no per-business timezone.
     */
    protected function timezoneOffsetForConversion(): ?int
    {
        return null;
    }

    /**
     * Prefer the model's offset; fall back to session / default UTC+7.
     */
    protected function getCurrentBusinessTimeoffset(): ?int
    {
        return $this->timezoneOffsetForConversion()
            ?? Timezone::getCurrentBusinessTimeoffset();
    }

    /**
     * Limit a UTC column to local calendar days (inclusive, yyyy-mm-dd).
     *
     * @param  Builder<static>  $query
     */
    public function scopeLocalDateBetween(Builder $query, string $column, ?string $from, ?string $to): void
    {
        if (filled($from)) {
            $query->where($column, '>=', Timezone::localDayToUtcRange($from)[0]);
        }
        if (filled($to)) {
            $query->where($column, '<=', Timezone::localDayToUtcRange($to)[1]);
        }
    }

    /**
     * Convert a datetime field to local time for the current business.
     */
    public function getLocalTime(string $field, ?int $timezoneOffset = null, string $format = 'Y-m-d H:i:s'): ?string
    {
        $value = $this->getAttribute($field);

        if ($value === null) {
            return null;
        }

        return self::convertToLocalTime($value, $timezoneOffset ?? $this->getCurrentBusinessTimeoffset(), $format);
    }

    /**
     * Format a UTC field in local time, with optional Indonesian translatedFormat.
     */
    public function formatLocalTime(string $field, string $format = 'd M Y, H:i', bool $translated = true): ?string
    {
        $local = $this->getLocalTime($field);

        if ($local === null) {
            return null;
        }

        $carbon = Carbon::parse($local);

        return $translated ? $carbon->translatedFormat($format) : $carbon->format($format);
    }

    /**
     * Get the timezone offset as a formatted string (e.g. "GMT+07:00").
     */
    public function getTimezoneOffsetStringAttribute(): string
    {
        $timeoffset = $this->getCurrentBusinessTimeoffset();

        if ($timeoffset === null) {
            return 'GMT+00:00';
        }

        $hours = (int) floor($timeoffset / 60);
        $minutes = abs($timeoffset) % 60;

        return 'GMT'.($hours < 0 ? '-' : '+').str_pad((string) abs($hours), 2, '0', STR_PAD_LEFT).':'.str_pad((string) $minutes, 2, '0', STR_PAD_LEFT);
    }
}
