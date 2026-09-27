<?php

namespace App\Services\Mayar;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class MayarClient
{
    /** @param  array<string, mixed>  $payload */
    public function createPayment(array $payload): array
    {
        $response = $this->http()
            ->retry(1, 500, fn ($exception) => $exception instanceof RequestException && $exception->response?->status() === 429)
            ->post($this->url('payments/create'), $payload);

        $body = $response->json();
        if (! $response->successful() || (int) ($body['statusCode'] ?? 0) !== 200) {
            throw new MayarException($this->errorMessage($body, $response->status()));
        }

        $data = $body['data'] ?? null;
        if (! is_array($data) || empty($data['id']) || empty($data['link'])) {
            throw new MayarException('Mayar did not return a payment link.');
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function getTransaction(string $id): array
    {
        $response = $this->http()
            ->retry(1, 500, fn ($exception) => $exception instanceof RequestException && $exception->response?->status() === 429)
            ->get($this->url('transactions/'.$id));

        $body = $response->json();
        if (! $response->successful() || (int) ($body['statusCode'] ?? 0) !== 200) {
            throw new MayarException($this->errorMessage($body, $response->status()));
        }

        $data = $body['data'] ?? null;
        if (! is_array($data)) {
            throw new MayarException('Mayar did not return transaction details.');
        }

        return $data;
    }

    private function http(): PendingRequest
    {
        $apiKey = (string) config('mayar.api_key');
        if ($apiKey === '') {
            throw new MayarException('Mayar is not configured.');
        }

        return Http::acceptJson()
            ->asJson()
            ->timeout(15)
            ->withToken($apiKey);
    }

    private function url(string $path): string
    {
        return rtrim((string) config('mayar.base_url'), '/').'/'.ltrim($path, '/');
    }

    private function errorMessage(mixed $body, int $status): string
    {
        $message = is_array($body) ? ($body['messages'] ?? $body['message'] ?? null) : null;

        return is_string($message) && $message !== ''
            ? $message
            : "Mayar request failed (HTTP {$status}).";
    }
}
