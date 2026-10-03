<?php

namespace App\Rules;

use App\Models\Product;
use App\Models\ProductBarcode;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The cashier looks up a scanned code by barcode and SKU, so a SKU must not
 * repeat another live product's SKU or one of its barcodes.
 */
class AvailableSku implements ValidationRule
{
    public function __construct(private readonly ?int $productId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $code = trim((string) $value);
        if ($code === '') {
            return;
        }

        $owner = Product::query()
            ->where('sku', $code)
            ->when($this->productId !== null, fn ($query) => $query->whereKeyNot($this->productId))
            ->first(['id', 'name']);
        if ($owner !== null) {
            $fail("SKU ini sudah dipakai oleh produk {$owner->name}.");

            return;
        }

        $barcodeOwner = ProductBarcode::query()
            ->where('barcode', $code)
            ->when($this->productId !== null, fn ($query) => $query->where('product_id', '!=', $this->productId))
            ->with('product:id,name')
            ->first()?->product;
        if ($barcodeOwner !== null) {
            $fail("SKU ini sudah dipakai sebagai barcode produk {$barcodeOwner->name}.");
        }
    }
}
