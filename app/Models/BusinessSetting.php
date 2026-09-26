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
 * @property string|null $receipt_footer
 */
#[Fillable(['business_id', 'name', 'address', 'phone', 'location_code', 'receipt_footer'])]
class BusinessSetting extends Model
{
    use AppActivityLog, BelongsToBusiness, SoftDeletes;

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

    /** @return array{name: string, address: string|null, phone: string|null, location_code: string, receipt_footer: string|null} */
    public function toSharedArray(): array
    {
        return [
            'name' => $this->name,
            'address' => $this->address,
            'phone' => $this->phone,
            'location_code' => $this->location_code,
            'receipt_footer' => $this->receipt_footer,
        ];
    }
}
