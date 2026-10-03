<?php

namespace App\Rules;

use App\Models\Product;
use App\Models\ProductBarcode;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A scanned code must resolve to exactly one product unit in the business, so it
 * cannot repeat another live barcode or equal another product's SKU.
 */
class AvailableBarcode implements ValidationRule
{
    public function __construct(private readonly ?int $productId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $code = trim((string) $value);
        if ($code === '') {
            return;
        }

        $owner = ProductBarcode::query()->where('barcode', $code)->with('product:id,name')->first()?->product;
        $owner ??= Product::query()
            ->where('sku', $code)
            ->when($this->productId !== null, fn ($query) => $query->whereKeyNot($this->productId))
            ->first(['id', 'name']);

        if ($owner !== null) {
            $fail($owner->id === $this->productId
                ? 'Barcode ini sudah terdaftar di produk ini.'
                : "Barcode ini sudah dipakai oleh produk {$owner->name}.");
        }
    }
}
