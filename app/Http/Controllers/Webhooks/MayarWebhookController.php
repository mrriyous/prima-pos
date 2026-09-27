<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\MayarWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MayarWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $expected = (string) config('mayar.webhook_token');
        $given = (string) ($request->query('token') ?: $request->bearerToken());
        abort_unless($expected !== '' && hash_equals($expected, $given), 401);

        $payload = $request->except('token');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        MayarWebhook::query()->create([
            'event' => is_string($payload['event'] ?? null) ? $payload['event'] : null,
            'mayar_product_id' => is_string($data['productId'] ?? null)
                ? $data['productId']
                : (is_string($data['id'] ?? null) ? $data['id'] : null),
            'mayar_transaction_id' => is_string($data['transactionId'] ?? null)
                ? $data['transactionId']
                : (is_string($data['id'] ?? null) ? $data['id'] : null),
            'payload' => $payload,
            'status' => MayarWebhook::STATUS_PENDING,
        ]);

        return response()->json(['ok' => true]);
    }
}
