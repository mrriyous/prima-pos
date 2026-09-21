<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductCategoryRequest;
use App\Models\User;
use App\Services\ProductCategoryService;
use Illuminate\Http\JsonResponse;

class ProductCategoryController extends Controller
{
    public function __construct(private readonly ProductCategoryService $categories) {}

    public function store(StoreProductCategoryRequest $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $category = $this->categories->create(
            $actor,
            (string) $request->validated('name'),
            (string) $request->validated('code'),
        );

        return response()->json([
            'message' => 'Kategori berhasil ditambahkan.',
            'category' => [
                'id' => $category->id,
                'name' => $category->name,
                'code' => $category->code,
            ],
        ], 201);
    }
}
