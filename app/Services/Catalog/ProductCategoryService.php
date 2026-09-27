<?php

namespace App\Services\Catalog;

use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductCategoryService
{
    /** @param array{name: string, code: string, parent_id?: int|null, description?: string|null} $data */
    public function create(User $actor, array $data): ProductCategory
    {
        return DB::transaction(function () use ($actor, $data): ProductCategory {
            $slug = $this->slug($data['name']);
            $bySlug = ProductCategory::withTrashed()
                ->where('slug', $slug)
                ->lockForUpdate()
                ->first();

            if ($bySlug && ! $bySlug->trashed()) {
                throw ValidationException::withMessages([
                    'name' => 'Kategori dengan nama tersebut sudah ada.',
                ]);
            }

            $this->guardCodeAvailable($data['code'], $bySlug?->id);

            $attributes = [
                'business_id' => $actor->business_id,
                'parent_id' => $data['parent_id'] ?? null,
                'name' => $data['name'],
                'code' => $data['code'],
                'slug' => $slug,
                'description' => $data['description'] ?? null,
                'is_active' => true,
            ];

            if ($bySlug) {
                $bySlug->restore();
                $bySlug->update($attributes);
                $category = $bySlug;
            } else {
                $category = ProductCategory::create($attributes);
            }

            activity()->performedOn($category)->causedBy($actor)->log('Kategori produk dibuat');

            return $category;
        });
    }

    /** @param array{name: string, code: string, parent_id?: int|null, description?: string|null} $data */
    public function update(User $actor, ProductCategory $category, array $data): ProductCategory
    {
        return DB::transaction(function () use ($actor, $category, $data): ProductCategory {
            $locked = ProductCategory::query()->lockForUpdate()->findOrFail($category->id);
            $slug = $this->slug($data['name']);

            if (ProductCategory::query()->where('slug', $slug)->where('id', '!=', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'name' => 'Kategori dengan nama tersebut sudah ada.',
                ]);
            }

            $this->guardCodeAvailable($data['code'], $locked->id);
            $this->guardValidParent($locked, $data['parent_id'] ?? null);

            $locked->update([
                'parent_id' => $data['parent_id'] ?? null,
                'name' => $data['name'],
                'code' => $data['code'],
                'slug' => $slug,
                'description' => $data['description'] ?? null,
                'is_active' => true,
            ]);

            activity()->performedOn($locked)->causedBy($actor)->log('Kategori produk diperbarui');

            return $locked;
        });
    }

    public function delete(User $actor, ProductCategory $category): void
    {
        DB::transaction(function () use ($actor, $category): void {
            $locked = ProductCategory::query()->lockForUpdate()->findOrFail($category->id);

            if ($locked->children()->exists()) {
                throw ValidationException::withMessages([
                    'category' => 'Pindahkan atau hapus kategori turunannya terlebih dahulu.',
                ]);
            }

            if ($locked->products()->exists()) {
                throw ValidationException::withMessages([
                    'category' => 'Kategori masih digunakan produk dan belum dapat dihapus.',
                ]);
            }

            activity()->performedOn($locked)->causedBy($actor)->log('Kategori produk dihapus');
            $locked->delete();
        });
    }

    private function slug(string $name): string
    {
        $slug = str($name)->slug()->toString();
        if ($slug === '') {
            throw ValidationException::withMessages([
                'name' => 'Nama kategori harus berisi huruf atau angka.',
            ]);
        }

        return $slug;
    }

    private function guardCodeAvailable(string $code, ?int $exceptId = null): void
    {
        $taken = ProductCategory::query()
            ->where('code', $code)
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'code' => 'Kode kategori sudah dipakai.',
            ]);
        }
    }

    private function guardValidParent(ProductCategory $category, ?int $parentId): void
    {
        while ($parentId !== null) {
            if ($parentId === $category->id) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Kategori induk tidak boleh berasal dari kategori turunannya.',
                ]);
            }

            $parentId = ProductCategory::query()->whereKey($parentId)->value('parent_id');
        }
    }
}
