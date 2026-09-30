<?php

namespace App\Services\Business;

use App\Models\BusinessSetting;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type ReceiptLine array{text: string, center: bool}
 * @phpstan-type ReceiptTemplate array{header: list<ReceiptLine>, footer: list<ReceiptLine>}
 */
class ReceiptTemplateService
{
    public const SECTIONS = ['header', 'footer'];

    public const MAX_LINES = 12;

    public const MAX_LINE_LENGTH = 120;

    /** @var array<string, string> */
    public const VARIABLES = [
        'nama_bisnis' => 'Nama bisnis',
        'nama_lokasi' => 'Nama lokasi',
        'kode_lokasi' => 'Kode lokasi',
        'alamat' => 'Alamat lokasi',
        'telepon' => 'Telepon lokasi',
        'email' => 'Email lokasi',
    ];

    private const TOKEN_PATTERN = '/\{([a-z_]+)\}/';

    /** @return ReceiptTemplate */
    public static function defaultTemplate(): array
    {
        return [
            'header' => [
                ['text' => '{nama_bisnis}', 'center' => true],
                ['text' => '{alamat}', 'center' => true],
                ['text' => '{telepon}', 'center' => true],
            ],
            'footer' => [
                ['text' => 'Terima kasih sudah berbelanja.', 'center' => true],
            ],
        ];
    }

    /** @return list<string> */
    public static function unknownVariables(string $text): array
    {
        preg_match_all(self::TOKEN_PATTERN, $text, $matches);

        return array_values(array_unique(array_filter(
            $matches[1],
            fn (string $key): bool => ! array_key_exists($key, self::VARIABLES),
        )));
    }

    /** @return ReceiptTemplate */
    public function template(?BusinessSetting $setting = null): array
    {
        $stored = ($setting ?? BusinessSetting::current())->receipt_template;
        if (! is_array($stored)) {
            return self::defaultTemplate();
        }

        $template = [];
        foreach (self::SECTIONS as $section) {
            $template[$section] = $this->normalizeLines($stored[$section] ?? []);
        }

        return $template;
    }

    /**
     * @param  ReceiptTemplate  $template
     */
    public function update(User $actor, array $template): BusinessSetting
    {
        return DB::transaction(function () use ($actor, $template): BusinessSetting {
            $setting = BusinessSetting::current();
            $normalized = [];
            foreach (self::SECTIONS as $section) {
                $normalized[$section] = $this->normalizeLines($template[$section] ?? []);
            }

            $setting->update(['receipt_template' => $normalized]);

            activity()->performedOn($setting)->causedBy($actor)->withProperties([
                'header_lines' => count($normalized['header']),
                'footer_lines' => count($normalized['footer']),
            ])->log('Pengaturan struk diperbarui');

            return $setting;
        });
    }

    /** @return array<string, string> */
    public function values(?Location $location, ?BusinessSetting $setting = null): array
    {
        $setting ??= BusinessSetting::current();

        return [
            'nama_bisnis' => trim((string) $setting->name),
            'nama_lokasi' => trim((string) $location?->name),
            'kode_lokasi' => trim((string) ($location->code ?? $setting->location_code)),
            'alamat' => $location !== null ? $location->formattedAddress() : trim((string) $setting->address),
            'telepon' => trim((string) ($location !== null ? $location->phone : $setting->phone)),
            'email' => trim((string) $location?->email),
        ];
    }

    /**
     * Variables with the values the chosen location would print, for the builder's picker and preview.
     *
     * @return list<array{key: string, token: string, label: string, value: string}>
     */
    public function variableOptions(?Location $location): array
    {
        $values = $this->values($location);

        return collect(self::VARIABLES)
            ->map(fn (string $label, string $key): array => [
                'key' => $key,
                'token' => '{'.$key.'}',
                'label' => $label,
                'value' => $values[$key],
            ])
            ->values()
            ->all();
    }

    /** The resolved footer lines joined for printers that take plain text; null when empty. */
    public function footerText(Location $location): ?string
    {
        $footer = collect($this->resolve($location)['footer'])->pluck('text')->implode("\n");

        return trim($footer) === '' ? null : $footer;
    }

    /**
     * A line whose variables resolve to an empty value is dropped, so "Telp: {telepon}" disappears
     * for an outlet without a phone. A line left intentionally blank stays as spacing.
     *
     * @return ReceiptTemplate
     */
    public function resolve(?Location $location, ?BusinessSetting $setting = null): array
    {
        $setting ??= BusinessSetting::current();
        $values = $this->values($location, $setting);
        $template = $this->template($setting);
        $resolved = [];

        foreach (self::SECTIONS as $section) {
            $resolved[$section] = [];
            foreach ($template[$section] as $line) {
                $text = $this->resolveLine($line['text'], $values);
                if ($text !== null) {
                    $resolved[$section][] = ['text' => $text, 'center' => $line['center']];
                }
            }
        }

        return $resolved;
    }

    /**
     * @param  array<string, string>  $values
     */
    private function resolveLine(string $text, array $values): ?string
    {
        $missing = false;
        $resolved = preg_replace_callback(self::TOKEN_PATTERN, function (array $match) use ($values, &$missing): string {
            $value = $values[$match[1]] ?? '';
            if ($value === '') {
                $missing = true;
            }

            return $value;
        }, $text);

        return $missing ? null : trim((string) $resolved);
    }

    /** @return list<ReceiptLine> */
    private function normalizeLines(mixed $lines): array
    {
        if (! is_array($lines)) {
            return [];
        }

        return collect($lines)
            ->filter(fn (mixed $line): bool => is_array($line))
            ->take(self::MAX_LINES)
            ->map(fn (array $line): array => [
                'text' => mb_substr(trim((string) ($line['text'] ?? '')), 0, self::MAX_LINE_LENGTH),
                'center' => filter_var($line['center'] ?? true, FILTER_VALIDATE_BOOLEAN),
            ])
            ->values()
            ->all();
    }
}
