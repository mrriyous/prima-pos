<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HeldTransactionController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\LabelPrintingController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PosMachineController;
use App\Http\Controllers\ProductCategoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SaleReturnController;
use App\Http\Controllers\ShiftReportController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StoreOperationController;
use App\Support\Access;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified', 'active'])->group(function () {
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
            Route::get('inventory/products', [InventoryController::class, 'searchProducts'])->name('inventory.products.search');
            Route::post('inventory/receipts', [InventoryController::class, 'receive'])->name('inventory.receipts.store');
            Route::post('inventory/issues', [InventoryController::class, 'issue'])->name('inventory.issues.store');
            Route::post('inventory/adjustments', [InventoryController::class, 'adjust'])->name('inventory.adjustments.store');
        });

        Route::resource('team', StaffController::class)->except(['show', 'create', 'edit'])->parameters(['team' => 'user'])->middleware('can:'.Access::MANAGE_TEAM);
        Route::resource('pos-machines', PosMachineController::class)->except(['show', 'create', 'edit'])->middleware('can:'.Access::MANAGE_POS_MACHINES);
        Route::post('pos-machines/{pos_machine}/device-token', [PosMachineController::class, 'rotateDeviceToken'])
            ->middleware('can:'.Access::MANAGE_POS_MACHINES)
            ->name('pos-machines.device-token.rotate');

        $modules = [
            'customers' => ['customers.index', Access::MANAGE_CUSTOMERS, 'Pelanggan', 'Simpan profil pelanggan, riwayat belanja, dan catatan.', 'Buat profil pelanggan dan hubungkan dengan transaksi.'],
            'branches' => ['branches.index', Access::MANAGE_BRANCHES, 'Cabang', 'Ruang yang disiapkan untuk stok dan performa multi-cabang.', 'Tambahkan konteks cabang setelah alur kasir utama stabil.'],
            'suppliers' => ['suppliers.index', Access::MANAGE_SUPPLIERS, 'Pemasok', 'Ruang yang disiapkan untuk pemasok, pesanan pembelian, dan penerimaan barang.', 'Tambahkan pemasok setelah alur pergerakan stok tersedia.'],
        ];

        foreach ($modules as $uri => [$name, $ability, $title, $description, $nextStep]) {
            Route::inertia($uri, 'modules/Placeholder', compact('title', 'description', 'nextStep'))->middleware('can:'.$ability)->name($name);
        }
    });

    Route::middleware('can:'.Access::USE_POS)->group(function () {
        Route::get('pos', [PosController::class, 'index'])->name('pos.index');
        Route::post('pos/checkout', [PosController::class, 'checkout'])->name('pos.checkout');
        Route::get('pos/held-transactions', [HeldTransactionController::class, 'index'])->name('pos.held-transactions.index');
        Route::post('pos/held-transactions', [HeldTransactionController::class, 'store'])->name('pos.held-transactions.store');
        Route::post('pos/held-transactions/{heldTransaction}/recall', [HeldTransactionController::class, 'recall'])->name('pos.held-transactions.recall');
    });
    Route::middleware('can:'.Access::VIEW_SALES)->group(function () {
        Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
        Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
    });
    Route::middleware('can:'.Access::MANAGE_RETURNS)->group(function () {
        Route::post('sales/{sale}/returns', [SaleReturnController::class, 'store'])->name('sales.returns.store');
        Route::post('sales/{sale}/void', [SaleReturnController::class, 'void'])->name('sales.void');
    });
    Route::middleware('can:'.Access::OPERATE_SHIFT)->prefix('store-operations')->name('store-operations.')->group(function () {
        Route::get('/', [StoreOperationController::class, 'index'])->name('index');
        Route::post('/open', [StoreOperationController::class, 'open'])->name('open');
        Route::post('/movements', [StoreOperationController::class, 'movement'])->name('movements.store');
        Route::post('/close', [StoreOperationController::class, 'close'])->name('close');
    });

});

require __DIR__.'/settings.php';
