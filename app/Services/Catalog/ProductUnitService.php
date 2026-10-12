<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductUnitService
{
    public function __construct(
        private readonly ProductBarcodeService $barcodes,
        private readonly ProductPricingService $pricing,
    ) {}

    /** @param array{name: string, abbreviation: string, price: int|float|string, price_wholesale: int|float|string, allows_decimal_quantity?: bool} $data */
    public function createBase(Product $product, array $data): ProductUnit
    {
        return DB::transaction(function () use ($product, $data): ProductUnit {
            $unit = $product->units()->create([
                'name' => $data['name'],
                'abbreviation' => $data['abbreviation'],
                'conversion_quantity' => 1,
                'allows_decimal_quantity' => $data['allows_decimal_quantity'] ?? false,
                'is_base_unit' => true,
                'is_default_sale_unit' => true,
                'is_default_purchase_unit' => true,
                'is_active' => true,
            ]);
            $this->setPrice($unit, $data);
            $product->update(['unit' => $unit->abbreviation]);

            return $unit;
        });
    }

    /** @param array{name: string, abbreviation: string, conversion_quantity: int|float|string, price: int|float|string, price_wholesale: int|float|string, is_default_sale_unit?: bool, is_default_purchase_unit?: bool, allows_decimal_quantity?: bool, barcode?: string|null} $data */
    public function create(Product $product, array $data): ProductUnit
    {
        return DB::transaction(function () use ($product, $data): ProductUnit {
            $unit = $product->units()->create([
                'name' => $data['name'],
                'abbreviation' => $data['abbreviation'],
                'conversion_quantity' => $data['conversion_quantity'],
                'allows_decimal_quantity' => $data['allows_decimal_quantity'] ?? false,
                'is_base_unit' => false,
                'is_default_sale_unit' => false,
                'is_default_purchase_unit' => false,
                'is_active' => true,
            ]);
            $this->setPrice($unit, $data);
            $this->assignRoles($unit, $data);
            if (filled($data['barcode'] ?? null)) {
                $this->barcodes->create($unit, ['barcode' => (string) $data['barcode']]);
            }

            return $unit;
        });
    }

    /** @param array{name: string, abbreviation: string, conversion_quantity?: int|float|string, price: int|float|string, price_wholesale: int|float|string, is_default_sale_unit?: bool, is_default_purchase_unit?: bool, allows_decimal_quantity?: bool} $data */
    public function update(ProductUnit $unit, array $data): ProductUnit
    {
        return DB::transaction(function () use ($unit, $data): ProductUnit {
            $attributes = [
                'name' => $data['name'],
                'abbreviation' => $data['abbreviation'],
                'allows_decimal_quantity' => $data['allows_decimal_quantity'] ?? $unit->allows_decimal_quantity,
            ];
            if (! $unit->is_base_unit && isset($data['conversion_quantity'])
                && round((float) $data['conversion_quantity'], 4) !== round((float) $unit->conversion_quantity, 4)) {
                if ($unit->isUsed()) {
                    throw ValidationException::withMessages([
                        'conversion_quantity' => 'Isi satuan tidak bisa diubah karena sudah dipakai di transaksi atau stok. Tambahkan satuan baru, lalu hapus satuan ini.',
                    ]);
                }
                $attributes['conversion_quantity'] = $data['conversion_quantity'];
            }
            $unit->update($attributes);
            $this->setPrice($unit, $data);
            $this->assignRoles($unit, $data);
            if ($unit->is_base_unit) {
                $unit->product->update(['unit' => $unit->abbreviation]);
            }

            return $unit;
        });
    }

    public function delete(ProductUnit $unit): void
    {
        $blocker = match (true) {
            $unit->is_base_unit => 'Satuan dasar tidak bisa dihapus.',
            $unit->is_default_sale_unit => 'Jadikan satuan lain sebagai satuan Penjualan Utama sebelum menghapus satuan ini.',
            $unit->is_default_purchase_unit => 'Jadikan satuan lain sebagai satuan Pembelian Utama sebelum menghapus satuan ini.',
            default => null,
        };
        if ($blocker !== null) {
            throw ValidationException::withMessages(['unit' => $blocker]);
        }

        $this->remove($unit);
    }

    /** Removes a unit regardless of its roles; only for deleting the whole product. */
    public function remove(ProductUnit $unit): void
    {
        DB::transaction(function () use ($unit): void {
            $unit->barcodes()->get()->each(fn (ProductBarcode $barcode) => $barcode->delete());
            $unit->delete();
        });
    }

    /**
     * A new price row only when an amount changes, so price history stays meaningful.
     *
     * @param  array{price: int|float|string, price_wholesale: int|float|string}  $data
     */
    private function setPrice(ProductUnit $unit, array $data): void
    {
        $amount = (float) $data['price'];
        $amountWholesale = (float) $data['price_wholesale'];
        if ($unit->mainRetailPrice()?->hasAmounts($amount, $amountWholesale)) {
            return;
        }

        $this->pricing->change($unit, $amount, $amountWholesale, null, now(), null, null, auth()->user(), main: true);
    }

    /**
     * Roles are only ever handed to a unit; the previous holder loses them, so
     * each product always keeps exactly one default sale and purchase unit.
     *
     * @param  array{is_default_sale_unit?: bool, is_default_purchase_unit?: bool}  $data
     */
    private function assignRoles(ProductUnit $unit, array $data): void
    {
        foreach (['is_default_sale_unit', 'is_default_purchase_unit'] as $role) {
            if (! ($data[$role] ?? false) || $unit->{$role}) {
                continue;
            }
            ProductUnit::query()->where('product_id', $unit->product_id)->where($role, true)->get()
                ->each(fn (ProductUnit $holder) => $holder->update([$role => false]));
            $unit->update([$role => true]);
        }
    }
}
