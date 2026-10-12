<?php

namespace App\Jobs;

use App\Models\Business;
use App\Models\DataImport;
use App\Models\Location;
use App\Models\User;
use App\Services\Import\DataImportProcessor;
use App\Support\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProcessDataImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 20;

    public int $maxExceptions = 3;

    public int $timeout = 300;

    public function __construct(public readonly int $importId) {}

    /** @return list<object> */
    public function middleware(): array
    {
        $businessId = DataImport::withoutGlobalScopes()->whereKey($this->importId)->value('business_id');

        return [(new WithoutOverlapping("data-import-business-{$businessId}"))->releaseAfter(30)->expireAfter(360)];
    }

    public function handle(DataImportProcessor $processor, TenantContext $tenant): void
    {
        $import = DataImport::withoutGlobalScopes()->findOrFail($this->importId);
        if ($import->status === DataImport::STATUS_COMPLETED) {
            return;
        }

        $business = Business::withoutGlobalScopes()->findOrFail($import->business_id);
        $location = $import->location_id === null
            ? Location::withoutGlobalScopes()->where('business_id', $business->id)->where('is_active', true)->orderBy('id')->first()
            : Location::withoutGlobalScopes()->findOrFail($import->location_id);
        $user = User::withoutGlobalScopes()->findOrFail($import->created_by);

        $import->update([
            'status' => DataImport::STATUS_PROCESSING,
            'started_at' => now(),
            'completed_at' => null,
            'failed_at' => null,
            'errors' => null,
        ]);

        try {
            $tenant->runAs($business, $location, function () use ($processor, $import, $user): void {
                Auth::setUser($user);

                DB::transaction(function () use ($processor, $import, $user): void {
                    $result = $processor->process($import->fresh(), $user);
                    $import->update([
                        'status' => DataImport::STATUS_COMPLETED,
                        'total_rows' => $result['total'],
                        'processed_rows' => $result['total'],
                        'success_count' => $result['successful'],
                        'failed_count' => 0,
                        'result_reference' => $result['reference'] ?? null,
                        'completed_at' => now(),
                    ]);
                });
            });
        } catch (ValidationException $exception) {
            $errors = collect($exception->errors())->flatten()->map(fn ($error) => (string) $error)->values()->all();
            $import->update([
                'status' => DataImport::STATUS_FAILED,
                'failed_count' => count($errors),
                'errors' => array_slice($errors, 0, 100),
                'failed_at' => now(),
            ]);
        } catch (Throwable $exception) {
            $this->markUnexpectedFailure($import, $exception);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $import = DataImport::withoutGlobalScopes()->find($this->importId);
        if ($import !== null && $import->status !== DataImport::STATUS_COMPLETED) {
            $this->markUnexpectedFailure($import, $exception ?? new \RuntimeException('Job import berhenti tanpa pesan kesalahan.'));
        }
    }

    private function markUnexpectedFailure(DataImport $import, Throwable $exception): void
    {
        $import->update([
            'status' => DataImport::STATUS_FAILED,
            'failed_count' => max(1, $import->failed_count),
            'errors' => ['Import tidak dapat diproses. Periksa file lalu coba lagi.'],
            'failed_at' => now(),
        ]);
    }
}
