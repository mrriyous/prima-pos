<?php

namespace App\Http\Controllers;

use App\Http\Requests\HoldTransactionRequest;
use App\Http\Resources\HeldTransactionResource;
use App\Models\HeldTransaction;
use App\Services\Sales\HeldTransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HeldTransactionController extends Controller
{
    public function __construct(private readonly HeldTransactionService $heldTransactions) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => HeldTransactionResource::collection($this->heldTransactions->available($request->user()))->resolve($request),
        ]);
    }

    public function store(HoldTransactionRequest $request): JsonResponse
    {
        $heldTransaction = $this->heldTransactions->hold($request->user(), $request->validated());

        return response()->json([
            'message' => 'Transaksi berhasil di-Hold.',
            'held_transaction' => HeldTransactionResource::make($heldTransaction)->resolve($request),
        ], 201);
    }

    public function recall(Request $request, HeldTransaction $heldTransaction): JsonResponse
    {
        $heldTransaction = $this->heldTransactions->recall($request->user(), $heldTransaction);

        return response()->json([
            'message' => 'Transaksi berhasil di-Recall ke keranjang.',
            'held_transaction' => HeldTransactionResource::make($heldTransaction)->resolve($request),
        ]);
    }
}
