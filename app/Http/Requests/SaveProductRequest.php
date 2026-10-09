<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Rules\AvailableSku;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveProductRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $product = $this->route('product');
        $productId = $product instanceof Product ? (int) $product->getKey() : null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:100', new AvailableSku($productId)],
            'product_category_id' => ['nullable', 'integer', Rule::exists('product_categories', 'id')->where(fn ($query) => $query
                ->where('business_id', $this->user()?->business_id)
                ->whereNull('deleted_at'))],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'minimum_stock' => ['required', 'numeric', 'min:0'],
            'is_active' => ['required', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240', 'dimensions:min_width=256,min_height=256,max_width=6000,max_height=6000'],
            'image_crop' => ['nullable', 'required_with:image', 'array:left,top,width,height'],
            'image_crop.left' => ['required_with:image', 'numeric', 'min:0'],
            'image_crop.top' => ['required_with:image', 'numeric', 'min:0'],
            'image_crop.width' => ['required_with:image', 'numeric', 'min:128'],
            'image_crop.height' => ['required_with:image', 'numeric', 'min:128'],
            'remove_image' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->hasFile('image') && $this->boolean('remove_image')) {
                $validator->errors()->add('image', 'Pilih gambar baru atau hapus gambar lama, bukan keduanya.');
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['sku' => Str::upper(trim((string) $this->input('sku')))]);
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama produk', 'sku' => 'SKU', 'product_category_id' => 'kategori',
            'cost_price' => 'harga modal', 'minimum_stock' => 'stok minimum',
            'image' => 'gambar produk', 'image_crop' => 'area potong gambar',
        ];
    }

    public function messages(): array
    {
        return [
            'image.image' => 'File harus berupa gambar.',
            'image.mimes' => 'Gambar produk harus berformat JPG, PNG, atau WebP.',
            'image.max' => 'Ukuran gambar produk maksimal 10 MB.',
            'image.dimensions' => 'Dimensi gambar minimal 256×256 dan maksimal 6000×6000 piksel.',
            'image_crop.required_with' => 'Atur area potong untuk gambar produk.',
        ];
    }

    /** @return array{name: string, sku: string, cost_price: float, product_category_id: int|null, minimum_stock: float, is_active: bool, image: UploadedFile|null, image_crop: array{left: float, top: float, width: float, height: float}|null, remove_image: bool} */
    public function productData(): array
    {
        $validated = $this->validated();
        $image = $this->file('image');
        $crop = isset($validated['image_crop']) && is_array($validated['image_crop'])
            ? [
                'left' => (float) $validated['image_crop']['left'],
                'top' => (float) $validated['image_crop']['top'],
                'width' => (float) $validated['image_crop']['width'],
                'height' => (float) $validated['image_crop']['height'],
            ]
            : null;

        return [
            'name' => (string) $validated['name'], 'sku' => (string) $validated['sku'],
            'cost_price' => (float) $validated['cost_price'],
            'product_category_id' => isset($validated['product_category_id']) ? (int) $validated['product_category_id'] : null,
            'minimum_stock' => (float) $validated['minimum_stock'], 'is_active' => (bool) $validated['is_active'],
            'image' => $image instanceof UploadedFile ? $image : null,
            'image_crop' => $crop,
            'remove_image' => $this->boolean('remove_image'),
        ];
    }
}
