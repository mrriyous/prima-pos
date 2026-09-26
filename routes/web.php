<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\LabelPrintingController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\PosMachineController;
use App\Http\Controllers\ProductCategoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SaleReturnController;
use App\Http\Controllers\ShiftReportController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StockReceivingController;
use App\Support\Access;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified', 'active', 'tenant'])->group(function () {
    Route::middleware('management')->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::get('shifts', [ShiftReportController::class, 'index'])->middleware('can:'.Access::SUPERVISE_SHIFTS)->name('shifts.index');
        Route::post('shifts/{shift}/stop', [ShiftReportController::class, 'stop'])->middleware('can:'.Access::SUPERVISE_SHIFTS)->name('shifts.stop');
        Route::inertia('reports', 'reports/Index')->middleware('can:'.Access::VIEW_REPORTS)->name('reports.index');
        Route::resource('products', ProductController::class)->except('show')->middleware('can:'.Access::MANAGE_CATALOG);
        Route::post('product-categories', [ProductCategoryController::class, 'store'])
            ->middleware('can:'.Access::MANAGE_CATALOG)
            ->name('product-categories.store');

        Route::middleware('can:'.Access::PRINT_LABELS)->prefix('label-printing')->name('label-printing.')->group(function () {
            Route::get('/', [LabelPrintingController::class, 'index'])->name('index');
            Route::post('/batches', [LabelPrintingController::class, 'store'])->name('store');
            Route::post('/batches/{labelPrintBatch}/reprint', [LabelPrintingController::class, 'reprint'])->name('reprint');
            Route::get('/batches/{labelPrintBatch}/print', [LabelPrintingController::class, 'print'])->name('print');
        });

        Route::middleware('can:'.Access::MANAGE_INVENTORY)->group(function () {
            Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
            Route::get('inventory/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
            Route::get('inventory/products', [InventoryController::class, 'searchProducts'])->name('inventory.products.search');
            Route::post('inventory/issues', [InventoryController::class, 'issue'])->name('inventory.issues.store');
            Route::post('inventory/adjustments', [InventoryController::class, 'adjust'])->name('inventory.adjustments.store');
        });

        Route::prefix('stock-receivings')->name('stock-receivings.')->group(function () {
            Route::get('/', [StockReceivingController::class, 'index'])
                ->middleware('can:'.Access::VIEW_STOCK_RECEIVING)
                ->name('index');
            Route::get('/create', [StockReceivingController::class, 'create'])
                ->middleware('can:'.Access::CREATE_STOCK_RECEIVING)
                ->name('create');
            Route::post('/', [StockReceivingController::class, 'store'])
                ->middleware('can:'.Access::CREATE_STOCK_RECEIVING)
                ->name('store');
            Route::get('/products', [StockReceivingController::class, 'searchProducts'])
                ->middleware('can:'.Access::CREATE_STOCK_RECEIVING)
                ->name('products.search');
            Route::get('/{stockReceiving}', [StockReceivingController::class, 'show'])
                ->middleware('can:'.Access::VIEW_STOCK_RECEIVING)
                ->name('show');
            Route::get('/{stockReceiving}/edit', [StockReceivingController::class, 'edit'])
                ->middleware('can:'.Access::CREATE_STOCK_RECEIVING)
                ->name('edit');
            Route::put('/{stockReceiving}', [StockReceivingController::class, 'update'])
                ->middleware('can:'.Access::CREATE_STOCK_RECEIVING)
                ->name('update');
            Route::post('/{stockReceiving}/complete', [StockReceivingController::class, 'complete'])
                ->middleware('can:'.Access::COMPLETE_STOCK_RECEIVING)
                ->name('complete');
            Route::delete('/{stockReceiving}', [StockReceivingController::class, 'destroy'])
                ->middleware('can:'.Access::CREATE_STOCK_RECEIVING)
                ->name('destroy');
        });

        Route::resource('team', StaffController::class)->except(['show', 'create', 'edit'])->parameters(['team' => 'user'])->middleware('can:'.Access::MANAGE_TEAM);
        Route::put('team/{user}/password', [StaffController::class, 'updatePassword'])
            ->middleware('can:'.Access::MANAGE_TEAM)
            ->name('team.password.update');
        Route::resource('pos-machines', PosMachineController::class)->except(['show', 'create', 'edit'])->middleware('can:'.Access::MANAGE_POS_MACHINES);
        Route::resource('locations', LocationController::class)->except(['show', 'create', 'edit'])->middleware('can:'.Access::MANAGE_BRANCHES);
        Route::redirect('branches', '/locations')->middleware('can:'.Access::MANAGE_BRANCHES)->name('branches.index');
        Route::post('pos-machines/{pos_machine}/device-token', [PosMachineController::class, 'rotateDeviceToken'])
            ->middleware('can:'.Access::MANAGE_POS_MACHINES)
            ->name('pos-machines.device-token.rotate');
        Route::delete('pos-machines/{pos_machine}/device-token', [PosMachineController::class, 'revokeDeviceToken'])
            ->middleware('can:'.Access::MANAGE_POS_MACHINES)
            ->name('pos-machines.device-token.revoke');

        $modules = [
            'customers' => ['customers.index', Access::MANAGE_CUSTOMERS, 'Pelanggan', 'Simpan profil pelanggan, riwayat belanja, dan catatan.', 'Buat profil pelanggan dan hubungkan dengan transaksi.'],
            'suppliers' => ['suppliers.index', Access::MANAGE_SUPPLIERS, 'Pemasok', 'Ruang yang disiapkan untuk pemasok, pesanan pembelian, dan penerimaan barang.', 'Tambahkan pemasok setelah alur pergerakan stok tersedia.'],
        ];

        foreach ($modules as $uri => [$name, $ability, $title, $description, $nextStep]) {
            Route::inertia($uri, 'modules/Placeholder', compact('title', 'description', 'nextStep'))->middleware('can:'.$ability)->name($name);
        }

        Route::middleware('can:'.Access::VIEW_SALES)->group(function () {
            Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
            Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
        });
        Route::middleware('can:'.Access::MANAGE_RETURNS)->group(function () {
            Route::post('sales/{sale}/returns', [SaleReturnController::class, 'store'])->name('sales.returns.store');
            Route::post('sales/{sale}/void', [SaleReturnController::class, 'void'])->name('sales.void');
        });
    });
});

require __DIR__.'/settings.php';
