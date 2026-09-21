<?php

namespace App\Services;

use App\Models\ProductCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductCategoryService
{
    public function create(User $actor, string $name, string $code): ProductCategory
    {
        return DB::transaction(function () use ($actor, $name, $code): ProductCategory {
            $slug = str($name)->slug()->toString();
            if ($slug === '') {
                throw ValidationException::withMessages([
                    'name' => 'Nama kategori harus berisi huruf atau angka.',
                ]);
            }

            $bySlug = ProductCategory::withTrashed()
                ->where('slug', $slug)
                ->lockForUpdate()
                ->first();

            if ($bySlug && ! $bySlug->trashed()) {
                throw ValidationException::withMessages([
                    'name' => 'Kategori dengan nama tersebut sudah ada.',
                ]);
            }

            $codeTaken = ProductCategory::query()
                ->where('code', $code)
                ->when($bySlug, fn ($query) => $query->where('id', '!=', $bySlug->id))
                ->exists();

            if ($codeTaken) {
                throw ValidationException::withMessages([
                    'code' => 'Kode kategori sudah dipakai.',
                ]);
            }

            if ($bySlug) {
                $bySlug->restore();
                $bySlug->update(['name' => $name, 'code' => $code, 'is_active' => true]);
                $category = $bySlug;
            } else {
                $category = ProductCategory::create([
                    'name' => $name,
                    'code' => $code,
                    'slug' => $slug,
                    'is_active' => true,
                ]);
            }

            activity()
                ->performedOn($category)
                ->causedBy($actor)
                ->log('Kategori produk dibuat');

            return $category;
        });
    }
}
