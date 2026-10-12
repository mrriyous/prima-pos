<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDataImportRequest;
use App\Http\Resources\DataImportResource;
use App\Http\Resources\Paginated;
use App\Jobs\ProcessDataImport;
use App\Models\DataImport;
use App\Services\Import\DataImportTemplateService;
use App\Services\Import\SpreadsheetReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DataImportController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('settings/DataImport', [
            'imports' => Paginated::make(
                DataImport::query()->with(['creator', 'location'])->latest('id')->paginate(15),
                DataImportResource::class,
            ),
            'locations' => $request->user()->accessibleLocations()
                ->map(fn ($location): array => ['id' => $location->id, 'name' => $location->name, 'code' => $location->code])
                ->values(),
        ]);
    }

    public function store(StoreDataImportRequest $request, SpreadsheetReader $reader): RedirectResponse
    {
        $file = $request->file('file');
        try {
            $sheets = $reader->read($file->getRealPath());
        } catch (\Throwable) {
            return back()->withErrors(['file' => 'File Excel tidak dapat dibaca. Unduh dan gunakan template terbaru.']);
        }
        $type = match (true) {
            isset($sheets['Stok Awal']) => DataImport::TYPE_OPENING_STOCK,
            isset($sheets['Produk']) => DataImport::TYPE_PRODUCTS,
            default => $request->string('type')->toString(),
        };
        $locationId = null;
        if ($type === DataImport::TYPE_OPENING_STOCK) {
            $locationId = (int) $request->input('location_id');
            if (! $request->user()->accessibleLocations()->contains('id', $locationId)) {
                return back()->withErrors(['location_id' => 'Pilih lokasi yang tersedia untuk import stok awal.']);
            }
        }

        $checksum = hash_file('sha256', $file->getRealPath());
        $duplicate = DataImport::query()
            ->where('type', $type)
            ->where('file_checksum', $checksum)
            ->whereIn('status', [DataImport::STATUS_QUEUED, DataImport::STATUS_PROCESSING])
            ->exists();
        if ($duplicate) {
            return back()->withErrors(['file' => 'File yang sama masih menunggu atau sedang diproses.']);
        }

        $storedPath = $file->storeAs(
            'data-imports/'.$request->user()->business_id,
            Str::uuid().'.xlsx',
            'local',
        );
        $import = DataImport::create([
            'business_id' => $request->user()->business_id,
            'location_id' => $locationId,
            'created_by' => $request->user()->id,
            'type' => $type,
            'status' => DataImport::STATUS_QUEUED,
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => $storedPath,
            'file_checksum' => $checksum,
        ]);

        ProcessDataImport::dispatch($import->id)->afterCommit();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'File masuk antrean import. Statusnya dapat dipantau di riwayat.']);

        return to_route('data-imports.index');
    }

    public function productTemplate(DataImportTemplateService $templates): BinaryFileResponse
    {
        return response()->download($templates->productTemplate(), 'template-import-produk.xlsx')->deleteFileAfterSend(true);
    }

    public function openingStockTemplate(Request $request, DataImportTemplateService $templates): BinaryFileResponse
    {
        $validated = $request->validate(['location_id' => ['required', 'integer']]);
        $location = $request->user()->accessibleLocations()->firstWhere('id', (int) $validated['location_id']);
        abort_unless($location !== null, 403);

        return response()->download(
            $templates->openingStockTemplate(),
            'template-stok-awal-'.Str::slug($location->code).'.xlsx',
        )->deleteFileAfterSend(true);
    }
}
