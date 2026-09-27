<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property string|null $address
 * @property string|null $phone
 * @property string $location_code
 * @property array{header?: mixed, footer?: mixed}|null $receipt_template
 * @property-read string $name_display
 * @property-read string $address_display
 * @property-read string $phone_display
 * @property-read string $location_code_display
 */
#[Fillable(['business_id', 'name', 'address', 'phone', 'location_code', 'receipt_template'])]
class BusinessSetting extends Model
{
    use AppActivityLog, BelongsToBusiness, SoftDeletes;

    protected function casts(): array
    {
        return [
            'receipt_template' => 'array',
        ];
    }

    public static function current(): self
    {
        $existing = static::query()->orderBy('id')->first();
        if ($existing !== null) {
            return $existing;
        }

        return static::query()->create([
            'name' => 'Toko Utama',
            'location_code' => 'UTAMA',
        ]);
    }

    public function getNameDisplayAttribute(): string
    {
        return $this->displayText($this->name);
    }

    public function getAddressDisplayAttribute(): string
    {
        return $this->displayText($this->address);
    }

    public function getPhoneDisplayAttribute(): string
    {
        return $this->displayText($this->phone);
    }

    public function getLocationCodeDisplayAttribute(): string
    {
        return $this->displayText($this->location_code);
    }

    /** @return array{name: string, address: string|null, phone: string|null, location_code: string, name_display: string, address_display: string, phone_display: string, location_code_display: string} */
    public function toSharedArray(): array
    {
        return [
            'name' => $this->name,
            'address' => $this->address,
            'phone' => $this->phone,
            'location_code' => $this->location_code,
            'name_display' => $this->name_display,
            'address_display' => $this->address_display,
            'phone_display' => $this->phone_display,
            'location_code_display' => $this->location_code_display,
        ];
    }

    private function displayText(?string $value): string
    {
        $text = trim((string) $value);

        return $text === '' ? '—' : $text;
    }
}
