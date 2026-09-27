<?php

namespace App\Http\Requests;

use App\Models\ProductCategory;
use Illuminate\Validation\Rule;

class UpdateProductCategoryRequest extends StoreProductCategoryRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $rules = parent::rules();
        $category = $this->route('product_category');
        $categoryId = $category instanceof ProductCategory ? $category->getKey() : $category;
        $rules['parent_id'][] = Rule::notIn([(int) $categoryId]);

        return $rules;
    }
}
