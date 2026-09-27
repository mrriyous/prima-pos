<?php

namespace App\Http\Requests\Settings;

use App\Services\Business\ReceiptTemplateService;
use App\Support\Access;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdateReceiptSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Access::MANAGE_STORE) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];
        foreach (ReceiptTemplateService::SECTIONS as $section) {
            $lines = $this->input($section);
            $normalized[$section] = is_array($lines)
                ? array_values(array_map(fn (mixed $line): mixed => is_array($line) ? [
                    'text' => trim((string) ($line['text'] ?? '')),
                    'center' => $line['center'] ?? true,
                ] : $line, $lines))
                : $lines;
        }

        $this->merge($normalized);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [];
        foreach (ReceiptTemplateService::SECTIONS as $section) {
            $rules[$section] = ['present', 'array', 'max:'.ReceiptTemplateService::MAX_LINES];
            $rules["{$section}.*"] = ['array:text,center'];
            $rules["{$section}.*.text"] = [
                'nullable',
                'string',
                'max:'.ReceiptTemplateService::MAX_LINE_LENGTH,
                function (string $attribute, mixed $value, Closure $fail): void {
                    $unknown = ReceiptTemplateService::unknownVariables((string) $value);
                    if ($unknown !== []) {
                        $fail('Variabel {'.$unknown[0].'} tidak dikenal. Pilih variabel dari daftar.');
                    }
                },
            ];
            $rules["{$section}.*.center"] = ['required', 'boolean'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'header' => 'header struk',
            'footer' => 'footer struk',
            'header.*.text' => 'teks baris',
            'footer.*.text' => 'teks baris',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'header.max' => 'Header struk maksimal :max baris.',
            'footer.max' => 'Footer struk maksimal :max baris.',
        ];
    }

    /** @return array{header: list<array{text: string, center: bool}>, footer: list<array{text: string, center: bool}>} */
    public function template(): array
    {
        $validated = $this->validated();
        $template = [];
        foreach (ReceiptTemplateService::SECTIONS as $section) {
            $template[$section] = array_map(fn (array $line): array => [
                'text' => (string) ($line['text'] ?? ''),
                'center' => (bool) $line['center'],
            ], $validated[$section] ?? []);
        }

        return $template;
    }
}
