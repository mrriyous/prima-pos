<?php

namespace App\Services\Business;

use App\Models\PaymentMethod;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentMethodService
{
    public function ensureDefaults(): void
    {
        $defaults = [
            [
                'code' => PaymentMethod::CODE_CASH,
                'name' => 'Tunai',
                'is_system' => true,
                'affects_cash_drawer' => true,
                'sort_order' => 1,
                'fields' => [],
            ],
            [
                'code' => PaymentMethod::CODE_QRIS,
                'name' => 'QRIS',
                'is_system' => true,
                'affects_cash_drawer' => false,
                'sort_order' => 2,
                'fields' => [
                    ['key' => 'referensi', 'label' => 'Referensi', 'required' => true],
                ],
            ],
            [
                'code' => PaymentMethod::CODE_TRANSFER,
                'name' => 'Transfer',
                'is_system' => true,
                'affects_cash_drawer' => false,
                'sort_order' => 3,
                'fields' => [
                    ['key' => 'referensi', 'label' => 'Referensi', 'required' => true],
                ],
            ],
        ];

        foreach ($defaults as $default) {
            $exists = PaymentMethod::query()
                ->where('code', $default['code'])
                ->whereNull('deleted_at')
                ->exists();
            if ($exists) {
                continue;
            }

            PaymentMethod::query()->create([
                ...$default,
                'is_active' => true,
            ]);
        }
    }

    /** @return Collection<int, PaymentMethod> */
    public function all(): Collection
    {
        $this->ensureDefaults();

        return PaymentMethod::query()->ordered()->get();
    }

    /** @return list<array<string, mixed>> */
    public function forCheckout(): array
    {
        $this->ensureDefaults();

        return array_values(PaymentMethod::query()
            ->active()
            ->ordered()
            ->get()
            ->map(fn (PaymentMethod $method): array => $method->toCheckoutArray())
            ->all());
    }

    /**
     * @param  list<array<string, mixed>>  $methods
     */
    public function catalogVersion(array $methods): string
    {
        return hash('sha256', json_encode($methods, JSON_THROW_ON_ERROR));
    }

    /** @return list<array<string, mixed>> */
    public function forSettings(): array
    {
        return array_values($this->all()
            ->map(fn (PaymentMethod $method): array => $method->toSettingsArray())
            ->all());
    }

    /** @return list<array{value: string, label: string}> */
    public function filterOptions(): array
    {
        return [
            ['value' => 'all', 'label' => 'Semua metode'],
            ...$this->all()->map(fn (PaymentMethod $method): array => ['value' => $method->code, 'label' => $method->name])->values()->all(),
        ];
    }

    public function findActiveByCode(string $code): ?PaymentMethod
    {
        $this->ensureDefaults();

        return PaymentMethod::query()
            ->active()
            ->where('code', $code)
            ->first();
    }

    private function findForOfflineSale(string $code): ?PaymentMethod
    {
        $this->ensureDefaults();

        return PaymentMethod::withTrashed()
            ->where('code', $code)
            ->orderByRaw('deleted_at IS NOT NULL')
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  array{
     *     name: string,
     *     code?: string|null,
     *     is_active?: bool,
     *     sort_order?: int,
     *     fields?: list<array{label: string, required?: bool, key?: string|null}>
     * }  $data
     */
    public function create(User $actor, array $data): PaymentMethod
    {
        return DB::transaction(function () use ($actor, $data): PaymentMethod {
            $name = trim($data['name']);
            $code = $this->uniqueCode($data['code'] ?? null, $name);
            $fields = $this->normalizeFields($data['fields'] ?? []);

            $method = PaymentMethod::query()->create([
                'code' => $code,
                'name' => $name,
                'is_system' => false,
                'affects_cash_drawer' => false,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'sort_order' => (int) ($data['sort_order'] ?? $this->nextSortOrder()),
                'fields' => $fields,
            ]);

            activity()->performedOn($method)->causedBy($actor)->withProperties([
                'code' => $method->code,
                'name' => $method->name,
            ])->log('Metode pembayaran ditambahkan');

            return $method->fresh() ?? $method;
        });
    }

    /**
     * @param  array{
     *     name?: string,
     *     is_active?: bool,
     *     sort_order?: int,
     *     fields?: list<array{label: string, required?: bool, key?: string|null}>
     * }  $data
     */
    public function update(User $actor, PaymentMethod $method, array $data): PaymentMethod
    {
        if ($method->isImmutable()) {
            throw ValidationException::withMessages([
                'method' => 'Metode Tunai tidak dapat diubah.',
            ]);
        }

        return DB::transaction(function () use ($actor, $method, $data): PaymentMethod {
            $locked = PaymentMethod::query()->whereKey($method->id)->lockForUpdate()->firstOrFail();
            if ($locked->isImmutable()) {
                throw ValidationException::withMessages([
                    'method' => 'Metode Tunai tidak dapat diubah.',
                ]);
            }

            $payload = [];
            if (array_key_exists('name', $data)) {
                $payload['name'] = trim((string) $data['name']);
            }
            if (array_key_exists('is_active', $data)) {
                $payload['is_active'] = (bool) $data['is_active'];
            }
            if (array_key_exists('sort_order', $data)) {
                $payload['sort_order'] = (int) $data['sort_order'];
            }
            if (array_key_exists('fields', $data)) {
                $payload['fields'] = $this->normalizeFields($data['fields']);
            }

            if ($payload !== []) {
                $locked->update($payload);
            }

            activity()->performedOn($locked)->causedBy($actor)->withProperties([
                'code' => $locked->code,
                'name' => $locked->name,
            ])->log('Metode pembayaran diperbarui');

            return $locked->fresh() ?? $locked;
        });
    }

    public function delete(User $actor, PaymentMethod $method): void
    {
        if ($method->isImmutable()) {
            throw ValidationException::withMessages([
                'method' => 'Metode Tunai tidak dapat dihapus.',
            ]);
        }

        DB::transaction(function () use ($actor, $method): void {
            $locked = PaymentMethod::query()->whereKey($method->id)->lockForUpdate()->firstOrFail();
            if ($locked->isImmutable()) {
                throw ValidationException::withMessages([
                    'method' => 'Metode Tunai tidak dapat dihapus.',
                ]);
            }

            $locked->delete();

            activity()->performedOn($locked)->causedBy($actor)->withProperties([
                'code' => $locked->code,
                'name' => $locked->name,
            ])->log('Metode pembayaran dihapus');
        });
    }

    /**
     * Offline sales already collected the money, so a method that was deactivated,
     * deleted, or had its fields changed after $occurredAt must still be accepted.
     *
     * @param  array<string, mixed>|null  $values
     * @return array{
     *     method: PaymentMethod,
     *     fields: list<array{key: string, label: string, value: string}>,
     *     reference: string|null
     * }
     */
    public function resolveCheckoutPayment(string $code, ?array $values = null, ?string $legacyReference = null, ?CarbonInterface $occurredAt = null): array
    {
        $method = $occurredAt === null
            ? $this->findActiveByCode($code)
            : $this->findForOfflineSale($code);
        if (! $method instanceof PaymentMethod) {
            throw ValidationException::withMessages([
                'payment_method' => 'Metode pembayaran tidak tersedia.',
            ]);
        }
        $enforceRequired = $occurredAt === null || (
            $method->is_active
            && ! $method->trashed()
            && ($method->updated_at === null || $method->updated_at->lte($occurredAt))
        );

        $input = is_array($values) ? $values : [];
        if ($input === [] && filled($legacyReference) && ! $method->isCash()) {
            $definitions = $method->normalizedFields();
            $firstKey = $definitions[0]['key'] ?? 'referensi';
            $input[$firstKey] = (string) $legacyReference;
        }

        $captured = [];
        $errors = [];
        foreach ($method->normalizedFields() as $field) {
            $raw = $input[$field['key']] ?? '';
            $value = is_scalar($raw) ? trim((string) $raw) : '';
            if ($enforceRequired && $field['required'] && $value === '') {
                $errors['payment_fields.'.$field['key']] = $field['label'].' wajib diisi.';

                continue;
            }
            if ($value === '') {
                continue;
            }
            if (mb_strlen($value) > 150) {
                $errors['payment_fields.'.$field['key']] = $field['label'].' terlalu panjang.';

                continue;
            }
            $captured[] = [
                'key' => $field['key'],
                'label' => $field['label'],
                'value' => $value,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'method' => $method,
            'fields' => $captured,
            'reference' => $captured[0]['value'] ?? null,
        ];
    }

    /**
     * @param  array<int|string, mixed>  $fields  Raw field definitions from admin input
     * @return list<array{key: string, label: string, required: bool}>
     */
    public function normalizeFields(array $fields): array
    {
        $normalized = [];
        $usedKeys = [];

        foreach (array_values($fields) as $index => $field) {
            if (! is_array($field)) {
                continue;
            }
            $label = trim((string) ($field['label'] ?? ''));
            if ($label === '') {
                throw ValidationException::withMessages([
                    "fields.$index.label" => 'Label field wajib diisi.',
                ]);
            }
            if (mb_strlen($label) > 80) {
                throw ValidationException::withMessages([
                    "fields.$index.label" => 'Label field terlalu panjang.',
                ]);
            }

            $requestedKey = trim((string) ($field['key'] ?? ''));
            $baseKey = $requestedKey !== ''
                ? Str::slug($requestedKey, '_')
                : Str::slug($label, '_');
            if ($baseKey === '') {
                $baseKey = 'field_'.($index + 1);
            }
            $key = $baseKey;
            $suffix = 2;
            while (isset($usedKeys[$key])) {
                $key = $baseKey.'_'.$suffix;
                $suffix++;
            }
            $usedKeys[$key] = true;

            $normalized[] = [
                'key' => $key,
                'label' => $label,
                'required' => (bool) ($field['required'] ?? false),
            ];
        }

        if (count($normalized) > 8) {
            throw ValidationException::withMessages([
                'fields' => 'Maksimal 8 field per metode pembayaran.',
            ]);
        }

        return $normalized;
    }

    private function uniqueCode(?string $requested, string $name): string
    {
        $base = Str::slug(trim((string) $requested) !== '' ? (string) $requested : $name, '_');
        if ($base === '') {
            $base = 'metode';
        }
        $base = Str::limit($base, 40, '');
        $reserved = [
            PaymentMethod::CODE_CASH,
            PaymentMethod::CODE_QRIS,
            PaymentMethod::CODE_TRANSFER,
        ];
        if (in_array($base, $reserved, true)) {
            $base .= '_custom';
        }

        $code = $base;
        $suffix = 2;
        while (
            PaymentMethod::query()->where('code', $code)->whereNull('deleted_at')->exists()
            || in_array($code, $reserved, true)
        ) {
            $code = Str::limit($base, 36, '').'_'.$suffix;
            $suffix++;
        }

        return $code;
    }

    private function nextSortOrder(): int
    {
        return ((int) PaymentMethod::query()->max('sort_order')) + 1;
    }
}
