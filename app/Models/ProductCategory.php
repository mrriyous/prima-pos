<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['business_id', 'parent_id', 'name', 'code', 'slug', 'description', 'is_active'])]
class ProductCategory extends Model
{
    use AppActivityLog, BelongsToBusiness, SoftDeletes;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @param  Builder<static>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param  Builder<static>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('code')->orderBy('name');
    }

    /**
     * @param  Builder<static>  $query
     * @param  string|null  $parent  Parent category id, "none" for top-level categories, or null for all.
     */
    public function scopeUnderParent(Builder $query, ?string $parent): void
    {
        if ($parent === null) {
            return;
        }
        $parent === 'none'
            ? $query->whereNull('parent_id')
            : $query->where('parent_id', (int) $parent);
    }

    /** @param  Builder<static>  $query */
    public function scopeWithChildren(Builder $query): void
    {
        $query->whereHas('children');
    }

    /** @param  Builder<static>  $query */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if (blank($term)) {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $query->where(fn (Builder $inner) => $inner
            ->where('name', 'like', $like)
            ->orWhere('code', 'like', $like)
            ->orWhere('description', 'like', $like)
            ->orWhereHas('parent', fn (Builder $parent) => $parent->where('name', 'like', $like)));
    }

    public function getOptionLabelAttribute(): string
    {
        return $this->code.' · '.$this->name;
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** @return BelongsTo<ProductCategory, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<ProductCategory, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
