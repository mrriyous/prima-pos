<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Models\InventoryLocation;
use App\Models\Location;
use App\Models\User;
use App\Services\Catalog\OpeningStockImportService;
use App\Support\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ImportOpeningStockCommand extends Command
{
    protected $signature = 'products:import-opening-stock
        {business_id : ID bisnis tujuan}
        {--dry-run : Tampilkan hasil import tanpa menyimpan}';

    protected $description = 'Import produk dan stok awal dari resources/import/stock-october/STOCK-1.xlsx';

    public function handle(OpeningStockImportService $importer): int
    {
        $business = Business::query()->find((int) $this->argument('business_id'));
        if ($business === null) {
            $this->components->error("Bisnis dengan ID {$this->argument('business_id')} tidak ditemukan.");

            return self::FAILURE;
        }

        $path = resource_path('import/stock-october/STOCK-1.xlsx');
        if (! is_file($path)) {
            $this->components->error("File {$path} tidak ditemukan.");

            return self::FAILURE;
        }

        $admin = $this->actAsBusinessAdmin($business);
        if ($admin === null) {
            $this->components->error("Bisnis {$business->id} harus memiliki lokasi inventori dan Admin aktif.");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        // A dry run performs the real import, then rolls it back, so its preview is exact.
        DB::beginTransaction();
        try {
            ['results' => $results, 'receiving' => $receiving] = $importer->import($admin, $importer->rows($path), basename($path));
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            if (! $exception instanceof ValidationException) {
                throw $exception;
            }
            $this->components->error(collect($exception->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }

        $this->printResults($results);
        $summary = $this->summary($results);

        if ($dryRun) {
            $this->components->warn("Dry run, tidak ada yang disimpan. {$summary}.");
        } elseif ($receiving !== null) {
            $this->components->info("Stock Receiving {$receiving->number} selesai. {$summary}.");
        } else {
            $this->components->info("Tidak ada stok yang diimport. {$summary}.");
        }

        return self::SUCCESS;
    }

    /**
     * Points the app at the business's main stock location and signs in its first Admin,
     * who is recorded as the creator of the products and the Stock Receiving.
     */
    private function actAsBusinessAdmin(Business $business): ?User
    {
        $inventoryLocation = InventoryLocation::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();
        $admin = User::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();
        if ($inventoryLocation === null || $admin === null) {
            return null;
        }

        $location = Location::withoutGlobalScopes()->findOrFail($inventoryLocation->location_id);
        app(TenantContext::class)->set($business, $location, false);
        Auth::setUser($admin);

        return $admin;
    }

    /** @param list<array{row: int, name: string, status: string, sku: string|null, stock: string|null, note: string|null}> $results */
    private function printResults(array $results): void
    {
        $this->table(
            ['Baris', 'Produk', 'Status', 'SKU', 'Stok awal', 'Keterangan'],
            array_map(fn (array $result) => [
                $result['row'],
                $result['name'],
                $result['status'],
                $result['sku'] ?? '—',
                $result['stock'] ?? '—',
                $result['note'] ?? '',
            ], $results),
        );
    }

    /**
     * "Dibuat: 31, Tambah stok: 1, Dilewati: 3"
     *
     * @param  list<array{status: string}>  $results
     */
    private function summary(array $results): string
    {
        $counts = collect($results)->countBy('status');

        return collect([
            OpeningStockImportService::STATUS_CREATED,
            OpeningStockImportService::STATUS_STOCK_ADDED,
            OpeningStockImportService::STATUS_SKIPPED,
        ])->map(fn (string $status) => $status.': '.($counts[$status] ?? 0))->implode(', ');
    }
}
