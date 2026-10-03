<?php

namespace App\Services\Catalog;

use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Interfaces\EncodedImageInterface;
use Intervention\Image\Interfaces\ImageManagerInterface;
use Throwable;

class ProductImageService
{
    public const ORIGINAL = 'original';

    public const LARGE = 'cropped';

    public const MEDIUM = 'medium';

    public const THUMB = 'thumb';

    private const DISK = 'public';

    /** @var array<string, int> */
    private const SIZES = [
        self::LARGE => 1200,
        self::MEDIUM => 480,
        self::THUMB => 128,
    ];

    public function __construct(private readonly ImageManagerInterface $images) {}

    /**
     * @param  array{left: float, top: float, width: float, height: float}  $crop
     */
    public function store(Product $product, UploadedFile $upload, array $crop): string
    {
        $key = (string) Str::uuid();

        try {
            $image = $this->images->decodeSplFileInfo($upload);
            [$left, $top, $width, $height] = $this->normalizedCrop(
                $crop,
                $image->width(),
                $image->height(),
            );

            $this->write(
                $product,
                $key,
                self::ORIGINAL,
                (clone $image)->encode(new WebpEncoder(quality: 90, strip: true)),
            );

            $cropped = (clone $image)->crop($width, $height, $left, $top);
            foreach (self::SIZES as $variant => $size) {
                $this->write(
                    $product,
                    $key,
                    $variant,
                    (clone $cropped)
                        ->resize($size, $size)
                        ->encode(new WebpEncoder(quality: 86, strip: true)),
                );
            }

            return $key;
        } catch (ValidationException $exception) {
            $this->deleteByKey((int) $product->business_id, $key);
            throw $exception;
        } catch (Throwable $exception) {
            $this->deleteByKey((int) $product->business_id, $key);
            report($exception);

            throw ValidationException::withMessages([
                'image' => 'Gambar produk gagal diproses. Gunakan JPG, PNG, atau WebP yang valid.',
            ]);
        }
    }

    public function delete(Product $product, ?string $key = null): void
    {
        $key ??= $product->image_key;
        if ($key !== null && $key !== '') {
            $this->deleteByKey((int) $product->business_id, $key);
        }
    }

    public function deleteByKey(int $businessId, string $key): void
    {
        Storage::disk(self::DISK)->deleteDirectory("product-images/{$businessId}/{$key}");
    }

    public function url(Product $product, string $variant = self::LARGE): ?string
    {
        if (! $product->image_key || ! in_array($variant, [self::ORIGINAL, ...array_keys(self::SIZES)], true)) {
            return null;
        }

        return Storage::disk(self::DISK)->url($this->path($product, $product->image_key, $variant));
    }

    private function write(
        Product $product,
        string $key,
        string $variant,
        EncodedImageInterface $image,
    ): void {
        $stored = Storage::disk(self::DISK)->put(
            $this->path($product, $key, $variant),
            (string) $image,
        );

        if (! $stored) {
            throw new \RuntimeException("Failed to store product image variant [{$variant}].");
        }
    }

    /**
     * @param  array{left: float, top: float, width: float, height: float}  $crop
     * @return array{int, int, int, int}
     */
    private function normalizedCrop(array $crop, int $imageWidth, int $imageHeight): array
    {
        $left = max(0, (int) floor($crop['left']));
        $top = max(0, (int) floor($crop['top']));
        $width = (int) ceil($crop['width']);
        $height = (int) ceil($crop['height']);

        if (
            $width < 128 || $height < 128 ||
            abs($width - $height) > 1 ||
            $left >= $imageWidth || $top >= $imageHeight ||
            $left + $width > $imageWidth + 1 ||
            $top + $height > $imageHeight + 1
        ) {
            throw ValidationException::withMessages([
                'image_crop' => 'Area potong gambar tidak valid. Atur ulang posisi gambar.',
            ]);
        }

        return [
            $left,
            $top,
            min($width, $imageWidth - $left),
            min($height, $imageHeight - $top),
        ];
    }

    private function path(Product $product, string $key, string $variant): string
    {
        return "product-images/{$product->business_id}/{$key}/{$variant}.webp";
    }
}
