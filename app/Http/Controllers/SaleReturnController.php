<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReturnSaleRequest;
use App\Http\Requests\VoidSaleRequest;
use App\Models\Sale;
use App\Services\Sales\SaleReturnService;
use Illuminate\Http\RedirectResponse;

class SaleReturnController extends Controller
{
    public function __construct(private readonly SaleReturnService $returns) {}

    public function store(ReturnSaleRequest $request, Sale $sale): RedirectResponse
    {
        /** @var array<int, array{sale_item_id: int, quantity: int|float|string, disposition: string}> $items */
        $items = $request->validated('items');
        $this->returns->refund($request->user(), $sale, $items, (string) $request->validated('reason'));

        return to_route('sales.show', $sale)->with('success', 'Pengembalian berhasil diproses sesuai kondisi barang.');
    }

    public function void(VoidSaleRequest $request, Sale $sale): RedirectResponse
    {
        $this->returns->void($request->user(), $sale, (string) $request->validated('reason'));

        return to_route('sales.show', $sale)->with('success', 'Transaksi berhasil dibatalkan dan stok telah dikembalikan.');
    }
}
