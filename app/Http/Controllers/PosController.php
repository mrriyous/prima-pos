<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutSaleRequest;
use App\Http\Resources\SaleResource;
use App\Http\Resources\SellableProductResource;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Services\SaleCheckoutService;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    public function __construct(private readonly SaleCheckoutService $checkoutService) {}

    public function index(): Response
    {
        $products = ProductUnit::query()
            ->with(['product.category', 'product.inventoryBalances', 'barcodes', 'prices'])
            ->where('is_active', true)
            ->whereHas('product', fn ($query) => $query->where('is_active', true))
            ->orderBy('product_id')
            ->get();

        $categories = ProductCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('pos/Index', [
            'products' => SellableProductResource::collection($products)->resolve(),
            'categories' => $categories,
            'next_invoice_number' => $this->checkoutService->peekNextInvoiceNumber(),
        ]);
    }

    public function checkout(CheckoutSaleRequest $request): JsonResponse
    {
        /** @var array<int, array{product_id: int, product_unit_id?: int|null, barcode?: string|null, quantity: int, discount?: float|int|null, discount_percentage?: float|int|null, discount_reason?: string|null}> $items */
        $items = $request->validated('items');
        $sale = $this->checkoutService->checkout(
            $request->user(),
            (string) $request->validated('idempotency_key'),
            $items,
            (float) ($request->validated('discount') ?? 0),
            $request->validated('discount_percentage') === null ? null : (float) $request->validated('discount_percentage'),
            $request->validated('discount_reason'),
            (string) $request->validated('payment_method'),
            $request->validated('payment_reference'),
            (float) $request->validated('amount_received'),
        );

        return response()->json([
            'message' => 'Pembayaran berhasil dan penjualan sudah tersimpan.',
            'sale' => SaleResource::make($sale),
        ]);
    }
}
