<?php

use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CashMovementController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryOperationController;
use App\Http\Controllers\LabelPrintingController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PosMachineController;
use App\Http\Controllers\ProductBarcodeController;
use App\Http\Controllers\ProductCategoryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductPriceController;
use App\Http\Controllers\ProductUnitController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SaleReturnController;
use App\Http\Controllers\ShiftReportController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Controllers\StockReceivingController;
use App\Support\Access;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');
Route::get('terms-conditions', [LegalController::class, 'termsConditions'])->name('terms-and-conditions');
Route::get('privacy-policy', [LegalController::class, 'privacyPolicy'])->name('privacy-policy');

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:10,1')->name('register.store');
    Route::post('register/resend-code', [RegisterController::class, 'resend'])->middleware('throttle:10,1')->name('register.resend-code');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');
});

Route::middleware(['auth', 'verified', 'active', 'tenant', 'store.ready'])->group(function () {
    Route::middleware('management')->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::put('active-location', [StaffController::class, 'switchLocation'])->name('active-location.update');
        Route::get('shifts', [ShiftReportController::class, 'index'])->middleware('can:'.Access::SUPERVISE_SHIFTS)->name('shifts.index');
        Route::get('shifts/{shift}', [ShiftReportController::class, 'show'])->middleware('can:'.Access::SUPERVISE_SHIFTS)->whereNumber('shift')->name('shifts.show');
        Route::post('shifts/{shift}/stop', [ShiftReportController::class, 'stop'])->middleware('can:'.Access::SUPERVISE_SHIFTS)->name('shifts.stop');
        Route::get('cash-movements', [CashMovementController::class, 'index'])->middleware('can:'.Access::SUPERVISE_SHIFTS)->name('cash-movements.index');
        Route::prefix('reports')->middleware('can:'.Access::VIEW_REPORTS)->name('reports.')->group(function (): void {
            Route::get('/', [ReportsController::class, 'index'])->name('index');
            Route::get('{reportSlug}/export/csv', [ReportsController::class, 'export'])->name('export');
            Route::get('{reportSlug}', [ReportsController::class, 'show'])->name('show');
        });
        Route::middleware('can:'.Access::MANAGE_CATALOG)->group(function () {
            Route::get('products', [ProductController::class, 'index'])->name('products.index');
            Route::get('products/create', [ProductController::class, 'create'])->name('products.create');
            Route::post('products', [ProductController::class, 'store'])->name('products.store');
            Route::patch('products/bulk-status', [ProductController::class, 'bulkStatus'])->name('products.bulk-status');
            Route::delete('products/bulk', [ProductController::class, 'bulkDestroy'])->name('products.bulk-destroy');
            Route::get('products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
            Route::put('products/{product}', [ProductController::class, 'update'])->name('products.update');
            Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
            Route::scopeBindings()->group(function () {
                Route::post('products/{product}/units', [ProductUnitController::class, 'store'])->name('products.units.store');
                Route::put('products/{product}/units/{unit}', [ProductUnitController::class, 'update'])->name('products.units.update');
                Route::delete('products/{product}/units/{unit}', [ProductUnitController::class, 'destroy'])->name('products.units.destroy');
                Route::post('products/{product}/units/{unit}/prices', [ProductPriceController::class, 'store'])->name('products.units.prices.store');
                Route::put('products/{product}/units/{unit}/prices/{price}', [ProductPriceController::class, 'update'])->name('products.units.prices.update');
                Route::delete('products/{product}/units/{unit}/prices/{price}', [ProductPriceController::class, 'destroy'])->name('products.units.prices.destroy');
                Route::post('products/{product}/barcodes', [ProductBarcodeController::class, 'store'])->name('products.barcodes.store');
                Route::put('products/{product}/barcodes/{barcode}', [ProductBarcodeController::class, 'update'])->name('products.barcodes.update');
                Route::delete('products/{product}/barcodes/{barcode}', [ProductBarcodeController::class, 'destroy'])->name('products.barcodes.destroy');
            });

            Route::get('product-categories', [ProductCategoryController::class, 'index'])->name('product-categories.index');
            Route::post('product-categories', [ProductCategoryController::class, 'store'])->name('product-categories.store');
            Route::put('product-categories/{product_category}', [ProductCategoryController::class, 'update'])->name('product-categories.update');
            Route::delete('product-categories/{product_category}', [ProductCategoryController::class, 'destroy'])->name('product-categories.destroy');
        });

        Route::middleware('can:'.Access::PRINT_LABELS)->prefix('label-printing')->name('label-printing.')->group(function () {
            Route::get('/', [LabelPrintingController::class, 'index'])->name('index');
            Route::post('/batches', [LabelPrintingController::class, 'store'])->name('store');
            Route::post('/batches/{labelPrintBatch}/reprint', [LabelPrintingController::class, 'reprint'])->name('reprint');
            Route::get('/batches/{labelPrintBatch}/print', [LabelPrintingController::class, 'print'])->name('print');
        });

        Route::middleware('can:'.Access::MANAGE_INVENTORY)->group(function () {
            Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
            Route::get('inventory/export', [InventoryController::class, 'export'])->name('inventory.export');
            Route::get('inventory/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
            Route::get('inventory/products', [InventoryController::class, 'searchProducts'])->name('inventory.products.search');
            Route::get('inventory/adjustments', [InventoryOperationController::class, 'adjustments'])->name('inventory.adjustments.index');
            Route::get('inventory/adjustments/create', [InventoryOperationController::class, 'createAdjustment'])->name('inventory.adjustments.create');
            Route::post('inventory/adjustments', [InventoryOperationController::class, 'storeAdjustment'])->name('inventory.adjustments.store');
            Route::get('inventory/adjustments/{stockAdjustment:number}', [InventoryOperationController::class, 'showAdjustment'])->name('inventory.adjustments.show');
            Route::get('inventory/stock-opnames', [StockOpnameController::class, 'index'])->name('inventory.opnames.index');
            Route::get('inventory/stock-opnames/create', [StockOpnameController::class, 'create'])->name('inventory.opnames.create');
            Route::post('inventory/stock-opnames', [StockOpnameController::class, 'store'])->name('inventory.opnames.store');
            Route::get('inventory/stock-opnames/{stockOpname:number}', [StockOpnameController::class, 'show'])->name('inventory.opnames.show');
            Route::get('inventory/stock-opnames/{stockOpname:number}/edit', [StockOpnameController::class, 'edit'])->name('inventory.opnames.edit');
            Route::put('inventory/stock-opnames/{stockOpname:number}', [StockOpnameController::class, 'update'])->name('inventory.opnames.update');
            Route::post('inventory/stock-opnames/{stockOpname:number}/publish', [StockOpnameController::class, 'publish'])->name('inventory.opnames.publish');
            Route::post('inventory/stock-opnames/{stockOpname:number}/cancel', [StockOpnameController::class, 'cancel'])->name('inventory.opnames.cancel');
            Route::post('inventory/stock-opname-locations/{locationRun}/recount', [StockOpnameController::class, 'recount'])->name('inventory.opnames.recount');
            Route::post('inventory/stock-opname-locations/{locationRun}/approve', [StockOpnameController::class, 'approve'])->name('inventory.opnames.approve');
            Route::post('inventory/stock-opname-locations/{locationRun}/cancel', [StockOpnameController::class, 'cancelLocation'])->name('inventory.opnames.location.cancel');
            Route::post('inventory/stock-opname-assignments/{assignment}/reassign', [StockOpnameController::class, 'reassign'])->name('inventory.opnames.reassign');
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
            Route::get('/{stockReceiving:number}', [StockReceivingController::class, 'show'])
                ->middleware('can:'.Access::VIEW_STOCK_RECEIVING)
                ->name('show');
            Route::get('/{stockReceiving:number}/edit', [StockReceivingController::class, 'edit'])
                ->middleware('can:'.Access::CREATE_STOCK_RECEIVING)
                ->name('edit');
            Route::put('/{stockReceiving:number}', [StockReceivingController::class, 'update'])
                ->middleware('can:'.Access::CREATE_STOCK_RECEIVING)
                ->name('update');
            Route::post('/{stockReceiving:number}/complete', [StockReceivingController::class, 'complete'])
                ->middleware('can:'.Access::COMPLETE_STOCK_RECEIVING)
                ->name('complete');
            Route::delete('/{stockReceiving:number}', [StockReceivingController::class, 'destroy'])
                ->middleware('can:'.Access::CREATE_STOCK_RECEIVING)
                ->name('destroy');
        });

        Route::middleware('can:'.Access::MANAGE_TEAM)->group(function () {
            Route::get('team', [StaffController::class, 'index'])->name('team.index');
            Route::post('team', [StaffController::class, 'store'])->name('team.store');
            Route::put('team/{user}', [StaffController::class, 'update'])->name('team.update');
            Route::delete('team/{user}', [StaffController::class, 'destroy'])->name('team.destroy');
        });

        Route::middleware('can:'.Access::MANAGE_POS_MACHINES)->group(function () {
            Route::get('pos-machines', [PosMachineController::class, 'index'])->name('pos-machines.index');
            Route::post('pos-machines', [PosMachineController::class, 'store'])->name('pos-machines.store');
            Route::put('pos-machines/{pos_machine}', [PosMachineController::class, 'update'])->name('pos-machines.update');
            Route::delete('pos-machines/{pos_machine}', [PosMachineController::class, 'destroy'])->name('pos-machines.destroy');
            Route::post('pos-machines/{pos_machine}/device-token', [PosMachineController::class, 'rotateDeviceToken'])->name('pos-machines.device-token.rotate');
            Route::delete('pos-machines/{pos_machine}/device-token', [PosMachineController::class, 'revokeDeviceToken'])->name('pos-machines.device-token.revoke');
        });

        Route::middleware('can:'.Access::MANAGE_BRANCHES)->group(function () {
            Route::get('locations', [LocationController::class, 'index'])->name('locations.index');
            Route::post('locations', [LocationController::class, 'store'])->name('locations.store');
            Route::put('locations/{location}', [LocationController::class, 'update'])->name('locations.update');
            Route::delete('locations/{location}', [LocationController::class, 'destroy'])->name('locations.destroy');
            Route::redirect('branches', '/settings/business/locations')->name('branches.index');
        });

        $modules = [
            'customers' => ['customers.index', Access::MANAGE_CUSTOMERS, 'Pelanggan', 'Segera hadir. Profil pelanggan, riwayat belanja, dan catatan akan ada di sini.', 'Sementara itu, transaksi tetap tercatat tanpa data pelanggan.'],
            'suppliers' => ['suppliers.index', Access::MANAGE_SUPPLIERS, 'Pemasok', 'Ruang yang disiapkan untuk pemasok, pesanan pembelian, dan penerimaan barang.', 'Tambahkan pemasok setelah alur pergerakan stok tersedia.'],
        ];

        foreach ($modules as $uri => [$name, $ability, $title, $description, $nextStep]) {
            Route::inertia($uri, 'modules/Placeholder', compact('title', 'description', 'nextStep'))->middleware('can:'.$ability)->name($name);
        }

        Route::middleware('can:'.Access::VIEW_SALES)->group(function () {
            Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
            Route::get('sales/{sale:invoice_number}', [SaleController::class, 'show'])->name('sales.show');
        });
        Route::middleware('can:'.Access::MANAGE_RETURNS)->group(function () {
            Route::get('returns', [SaleReturnController::class, 'index'])->name('returns.index');
            Route::get('returns/{saleReturn:receipt_number}', [SaleReturnController::class, 'show'])->name('returns.show');
            Route::post('sales/{sale:invoice_number}/returns', [SaleReturnController::class, 'store'])->name('sales.returns.store');
            Route::post('sales/{sale:invoice_number}/void', [SaleReturnController::class, 'void'])->name('sales.void');
        });
    });
});

require __DIR__.'/settings.php';
