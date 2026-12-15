<?php

use App\Domain\Sales\Http\Controllers\PosController;
use App\Domain\Master\Http\Controllers\MasterEntityController;
use App\Domain\Master\Http\Controllers\ImportController;
use App\Domain\Master\Http\Controllers\ItemBarcodeController;
use App\Domain\Master\Http\Controllers\ItemController;
use App\Domain\Master\Http\Controllers\ItemImageController;
use App\Domain\Accounting\Http\Controllers\AccountController;
use App\Domain\Inventory\Http\Controllers\StockReportController;
use App\Domain\Accounting\Http\Controllers\AccountSettingController;
use App\Domain\Settings\Http\Controllers\CompanyProfileController;
use App\Domain\Settings\Http\Controllers\GeneralSettingsController;
use App\Domain\Settings\Http\Controllers\NumberingController;
use App\Domain\Inventory\Http\Controllers\OpeningStockController;
use App\Domain\Inventory\Http\Controllers\StockPositionController;
use App\Domain\Purchasing\Http\Controllers\PayablePaymentController;
use App\Domain\Purchasing\Http\Controllers\PayableReportController;
use App\Domain\Inventory\Http\Controllers\StockDocumentController;
use App\Domain\Purchasing\Http\Controllers\PurchaseDocumentController;
use App\Domain\Sales\Http\Controllers\SaleController;
use App\Domain\Sales\Http\Controllers\ReceivablePaymentController;
use App\Domain\Sales\Http\Controllers\ReceivableReportController;
use App\Domain\Sales\Http\Controllers\SaleReturnController;
use App\Domain\Master\MasterEntities;
use App\Domain\Accounting\Http\Controllers\CashTransactionController;
use App\Domain\Accounting\Http\Controllers\JournalController;
use App\Domain\Accounting\Http\Controllers\OpeningBalanceController;
use App\Domain\Accounting\Http\Controllers\OpeningDebtController;
use App\Domain\Accounting\Http\Controllers\PeriodController;
use App\Domain\Orders\Http\OrderController;
use App\Domain\Reports\DashboardData;
use App\Domain\Reports\Http\ReportController;
use App\Domain\Settings\Http\Controllers\BackupController;
use App\Domain\Settings\Http\Controllers\InvitationAcceptController;
use App\Domain\Settings\Http\Controllers\RoleController;
use App\Domain\Settings\Http\Controllers\UserController;
use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::get('/dashboard', function (DashboardData $data) {
    return Inertia::render('Dashboard', ['charts' => $data->build()]);
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware('auth')->prefix('master')->name('master.')
    ->where(['entity' => implode('|', MasterEntities::slugs())])
    ->group(function () {
        Route::get('{entity}', [MasterEntityController::class, 'index'])->name('crud.index');
        Route::post('{entity}', [MasterEntityController::class, 'store'])->name('crud.store');
        Route::put('{entity}/{id}', [MasterEntityController::class, 'update'])->whereNumber('id')->name('crud.update');
        Route::delete('{entity}/{id}', [MasterEntityController::class, 'destroy'])->whereNumber('id')->name('crud.destroy');
});


Route::middleware('auth')->prefix('master')->name('master.')->group(function () {
    Route::get('items', [ItemController::class, 'index'])->name('items.index');
    Route::get('items/lookup', [ItemController::class, 'lookup'])->name('items.lookup');
    Route::get('import', [ImportController::class, 'index'])->name('import.index');
    Route::get('import/{kind}/template', [ImportController::class, 'template'])->name('import.template');
    Route::post('import/{kind}', [ImportController::class, 'store'])->name('import.store');
    Route::get('items/{id}/serials', [ItemController::class, 'serials'])->whereNumber('id')->name('items.serials');
    Route::get('items/barcodes', ItemBarcodeController::class)->name('items.barcodes');
    Route::get('items/{id}/image', [ItemImageController::class, 'show'])->whereNumber('id')->name('items.image');
    Route::post('items/{id}/image', [ItemImageController::class, 'store'])->whereNumber('id')->name('items.image.store');
    Route::delete('items/{id}/image', [ItemImageController::class, 'destroy'])->whereNumber('id')->name('items.image.destroy');
    Route::get('items/create', [ItemController::class, 'create'])->name('items.create');
    Route::post('items', [ItemController::class, 'store'])->name('items.store');
    Route::get('items/{id}/edit', [ItemController::class, 'edit'])->whereNumber('id')->name('items.edit');
    Route::put('items/{id}', [ItemController::class, 'update'])->whereNumber('id')->name('items.update');
    Route::delete('items/{id}', [ItemController::class, 'destroy'])->whereNumber('id')->name('items.destroy');
});

Route::middleware('auth')->prefix('accounting')->name('accounting.')->group(function () {
    Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
    Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
    Route::put('accounts/{id}', [AccountController::class, 'update'])->whereNumber('id')->name('accounts.update');
    Route::delete('accounts/{id}', [AccountController::class, 'destroy'])->whereNumber('id')->name('accounts.destroy');
    Route::get('account-settings', [AccountSettingController::class, 'index'])->name('account-settings.index');
    Route::put('account-settings', [AccountSettingController::class, 'update'])->name('account-settings.update');
});

Route::middleware('auth')->prefix('settings')->name('settings.')->group(function () {
    Route::get('company', [CompanyProfileController::class, 'edit'])->name('company.edit');
    Route::put('company', [CompanyProfileController::class, 'update'])->name('company.update');
    Route::get('general', [GeneralSettingsController::class, 'edit'])->name('general.edit');
    Route::put('general', [GeneralSettingsController::class, 'update'])->name('general.update');
    Route::get('numbering', [NumberingController::class, 'index'])->name('numbering.index');
    Route::post('numbering', [NumberingController::class, 'store'])->name('numbering.store');
    Route::put('numbering/{id}', [NumberingController::class, 'update'])->whereNumber('id')->name('numbering.update');
    Route::delete('numbering/{id}', [NumberingController::class, 'destroy'])->whereNumber('id')->name('numbering.destroy');

    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::get('users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::post('users/invite', [UserController::class, 'invite'])->name('users.invite');
    Route::delete('invitations/{id}', [UserController::class, 'revokeInvitation'])->whereNumber('id')->name('invitations.destroy');
    Route::get('users/{id}/edit', [UserController::class, 'edit'])->whereNumber('id')->name('users.edit');
    Route::put('users/{id}', [UserController::class, 'update'])->whereNumber('id')->name('users.update');
    Route::delete('users/{id}', [UserController::class, 'destroy'])->whereNumber('id')->name('users.destroy');

    Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
    Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
    Route::get('roles/{id}', [RoleController::class, 'edit'])->whereNumber('id')->name('roles.edit');
    Route::put('roles/{id}', [RoleController::class, 'update'])->whereNumber('id')->name('roles.update');
    Route::delete('roles/{id}', [RoleController::class, 'destroy'])->whereNumber('id')->name('roles.destroy');

    Route::get('backup', [BackupController::class, 'index'])->name('backup.index');
    Route::get('backup/download', [BackupController::class, 'download'])->name('backup.download');
    Route::post('backup/restore', [BackupController::class, 'restore'])->name('backup.restore');
});

Route::middleware('auth')->prefix('inventory')->name('inventory.')->group(function () {
    Route::get('stock-position', [StockPositionController::class, 'index'])->name('stock-position.index');
    Route::get('opening-stocks', [OpeningStockController::class, 'index'])->name('opening-stocks.index');
    Route::post('opening-stocks', [OpeningStockController::class, 'store'])->name('opening-stocks.store');
    Route::put('opening-stocks/{id}', [OpeningStockController::class, 'update'])->whereNumber('id')->name('opening-stocks.update');
    Route::delete('opening-stocks/{id}', [OpeningStockController::class, 'destroy'])->whereNumber('id')->name('opening-stocks.destroy');
});

Route::middleware('auth')->prefix('inventory')->name('inventory.')->group(function () {
    Route::get('opname-load', [StockDocumentController::class, 'opnameLoad'])->name('opname.load');

    Route::prefix('documents/{kind}')->name('documents.')
        ->where(['kind' => 'adjustment-in|adjustment-out|opname|transfer'])
        ->group(function () {
            Route::get('/', [StockDocumentController::class, 'index'])->name('index');
            Route::get('create', [StockDocumentController::class, 'create'])->name('create');
            Route::post('/', [StockDocumentController::class, 'store'])->name('store');
            Route::get('{id}/edit', [StockDocumentController::class, 'edit'])->whereNumber('id')->name('edit');
            Route::put('{id}', [StockDocumentController::class, 'update'])->whereNumber('id')->name('update');
            Route::delete('{id}', [StockDocumentController::class, 'destroy'])->whereNumber('id')->name('destroy');
        });
});

Route::middleware('auth')->prefix('inventory')->name('inventory.')->group(function () {
    Route::get('stock-card', [StockReportController::class, 'card'])->name('stock-card.index');
    Route::get('stock-minimum', [StockReportController::class, 'minimum'])->name('stock-minimum.index');
    Route::get('stock-mutation', [StockReportController::class, 'mutation'])->name('stock-mutation.index');
});

Route::middleware('auth')->prefix('purchasing')->name('purchasing.')->group(function () {
    Route::get('supplier-purchases', [PurchaseDocumentController::class, 'supplierPurchases'])->name('supplier-purchases');
    Route::get('purchase-lines', [PurchaseDocumentController::class, 'purchaseLines'])->name('purchase-lines');

    Route::prefix('documents/{kind}')->name('documents.')
        ->where(['kind' => 'purchases|returns'])
        ->group(function () {
            Route::get('/', [PurchaseDocumentController::class, 'index'])->name('index');
            Route::get('create', [PurchaseDocumentController::class, 'create'])->name('create');
            Route::post('/', [PurchaseDocumentController::class, 'store'])->name('store');
            Route::get('{id}/edit', [PurchaseDocumentController::class, 'edit'])->whereNumber('id')->name('edit');
            Route::put('{id}', [PurchaseDocumentController::class, 'update'])->whereNumber('id')->name('update');
            Route::delete('{id}', [PurchaseDocumentController::class, 'destroy'])->whereNumber('id')->name('destroy');
        });
});


Route::middleware('auth')->prefix('purchasing')->name('purchasing.')->group(function () {
    Route::get('payments', [PayablePaymentController::class, 'index'])->name('payments.index');
    Route::get('payments/payables', [PayablePaymentController::class, 'payables'])->name('payments.payables');
    Route::get('payments/create', [PayablePaymentController::class, 'create'])->name('payments.create');
    Route::post('payments', [PayablePaymentController::class, 'store'])->name('payments.store');
    Route::get('payments/{id}/edit', [PayablePaymentController::class, 'edit'])->whereNumber('id')->name('payments.edit');
    Route::put('payments/{id}', [PayablePaymentController::class, 'update'])->whereNumber('id')->name('payments.update');
    Route::delete('payments/{id}', [PayablePaymentController::class, 'destroy'])->whereNumber('id')->name('payments.destroy');

    Route::get('payables', [PayableReportController::class, 'outstanding'])->name('payables.index');
    Route::get('price-history', [PayableReportController::class, 'priceHistory'])->name('price-history.index');
});

Route::middleware('auth')->prefix('sales')->name('sales.')->group(function () {
    Route::get('quote', [SaleController::class, 'quote'])->name('quote');

    Route::prefix('documents')->name('documents.')->group(function () {
        Route::get('/', [SaleController::class, 'index'])->name('index');
        Route::get('create', [SaleController::class, 'create'])->name('create');
        Route::post('/', [SaleController::class, 'store'])->name('store');
        Route::get('{id}/edit', [SaleController::class, 'edit'])->whereNumber('id')->name('edit');
        Route::put('{id}', [SaleController::class, 'update'])->whereNumber('id')->name('update');
        Route::delete('{id}', [SaleController::class, 'destroy'])->whereNumber('id')->name('destroy');
    });
});

Route::middleware('auth')->prefix('sales/pos')->name('sales.pos.')->group(function () {
    Route::get('/', [PosController::class, 'index'])->name('index');
    Route::get('scan', [PosController::class, 'scan'])->name('scan');
    Route::post('preview', [PosController::class, 'preview'])->name('preview');
    Route::post('checkout', [PosController::class, 'checkout'])->name('checkout');
    Route::get('history', [PosController::class, 'history'])->name('history');
    Route::get('sales/{id}/escpos', [PosController::class, 'escpos'])->whereNumber('id')->name('escpos');
    Route::get('display', [PosController::class, 'display'])->name('display');
    Route::post('drawer', [PosController::class, 'drawer'])->name('drawer');
    Route::get('sales/{id}/receipt', [PosController::class, 'receipt'])->whereNumber('id')->name('receipt');
    Route::delete('sales/{id}', [PosController::class, 'cancel'])->whereNumber('id')->name('cancel');
    Route::get('held', [PosController::class, 'held'])->name('held');
    Route::post('held', [PosController::class, 'hold'])->name('hold');
    Route::post('held/{id}/resume', [PosController::class, 'resume'])->whereNumber('id')->name('resume');
    Route::delete('held/{id}', [PosController::class, 'discard'])->whereNumber('id')->name('discard');
});

Route::middleware('auth')->prefix('sales')->name('sales.')->group(function () {
    Route::get('returns/customer-sales', [SaleReturnController::class, 'customerSales'])->name('returns.customer-sales');
    Route::get('returns/sale-lines', [SaleReturnController::class, 'saleLines'])->name('returns.sale-lines');
    Route::get('returns', [SaleReturnController::class, 'index'])->name('returns.index');
    Route::get('returns/create', [SaleReturnController::class, 'create'])->name('returns.create');
    Route::post('returns', [SaleReturnController::class, 'store'])->name('returns.store');
    Route::get('returns/{id}/edit', [SaleReturnController::class, 'edit'])->whereNumber('id')->name('returns.edit');
    Route::put('returns/{id}', [SaleReturnController::class, 'update'])->whereNumber('id')->name('returns.update');
    Route::delete('returns/{id}', [SaleReturnController::class, 'destroy'])->whereNumber('id')->name('returns.destroy');

    Route::get('receipts/receivables', [ReceivablePaymentController::class, 'receivables'])->name('receipts.receivables');
    Route::get('receipts', [ReceivablePaymentController::class, 'index'])->name('receipts.index');
    Route::get('receipts/create', [ReceivablePaymentController::class, 'create'])->name('receipts.create');
    Route::post('receipts', [ReceivablePaymentController::class, 'store'])->name('receipts.store');
    Route::get('receipts/{id}/edit', [ReceivablePaymentController::class, 'edit'])->whereNumber('id')->name('receipts.edit');
    Route::put('receipts/{id}', [ReceivablePaymentController::class, 'update'])->whereNumber('id')->name('receipts.update');
    Route::delete('receipts/{id}', [ReceivablePaymentController::class, 'destroy'])->whereNumber('id')->name('receipts.destroy');

    Route::get('receivables', [ReceivableReportController::class, 'outstanding'])->name('receivables.index');
    Route::get('price-history', [ReceivableReportController::class, 'priceHistory'])->name('price-history.index');
});

Route::middleware('auth')->prefix('accounting')->name('accounting.')->group(function () {
    Route::get('journals', [JournalController::class, 'index'])->name('journals.index');
    Route::get('journals/create', [JournalController::class, 'create'])->name('journals.create');
    Route::post('journals', [JournalController::class, 'store'])->name('journals.store');
    Route::get('journals/{id}', [JournalController::class, 'show'])->whereNumber('id')->name('journals.show');
    Route::post('journals/{id}/reverse', [JournalController::class, 'reverse'])->whereNumber('id')->name('journals.reverse');

    Route::get('periods', [PeriodController::class, 'index'])->name('periods.index');
    Route::post('periods/close', [PeriodController::class, 'close'])->name('periods.close');
    Route::post('periods/{id}/reopen', [PeriodController::class, 'reopen'])->whereNumber('id')->name('periods.reopen');

    Route::get('opening-balances', [OpeningBalanceController::class, 'edit'])->name('opening-balances.edit');
    Route::put('opening-balances', [OpeningBalanceController::class, 'update'])->name('opening-balances.update');

    Route::prefix('opening-debts/{kind}')->name('opening-debts.')->where(['kind' => 'payable|receivable'])->group(function () {
        Route::get('/', [OpeningDebtController::class, 'index'])->name('index');
        Route::get('create', [OpeningDebtController::class, 'create'])->name('create');
        Route::post('/', [OpeningDebtController::class, 'store'])->name('store');
        Route::get('{id}/edit', [OpeningDebtController::class, 'edit'])->whereNumber('id')->name('edit');
        Route::put('{id}', [OpeningDebtController::class, 'update'])->whereNumber('id')->name('update');
        Route::delete('{id}', [OpeningDebtController::class, 'destroy'])->whereNumber('id')->name('destroy');
    });

    Route::prefix('cash/{type}')->name('cash.')->where(['type' => 'in|out|transfer'])->group(function () {
        Route::get('/', [CashTransactionController::class, 'index'])->name('index');
        Route::get('create', [CashTransactionController::class, 'create'])->name('create');
        Route::post('/', [CashTransactionController::class, 'store'])->name('store');
        Route::get('{id}/edit', [CashTransactionController::class, 'edit'])->whereNumber('id')->name('edit');
        Route::put('{id}', [CashTransactionController::class, 'update'])->whereNumber('id')->name('update');
        Route::delete('{id}', [CashTransactionController::class, 'destroy'])->whereNumber('id')->name('destroy');
    });
});

Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('invitation/{token}', [InvitationAcceptController::class, 'show'])->where('token', '[A-Za-z0-9]+')->name('invitation.show');
    Route::post('invitation/{token}', [InvitationAcceptController::class, 'store'])->where('token', '[A-Za-z0-9]+')->name('invitation.store');
});

Route::middleware('auth')->group(function () {
    foreach (['sales' => 'sale', 'purchasing' => 'purchase'] as $module => $kind) {
        Route::prefix("{$module}/orders")->name("{$module}.orders.")->group(function () use ($kind) {
            Route::get('/', [OrderController::class, 'index'])->defaults('kind', $kind)->name('index');
            Route::get('create', [OrderController::class, 'create'])->defaults('kind', $kind)->name('create');
            Route::post('/', [OrderController::class, 'store'])->defaults('kind', $kind)->name('store');
            Route::get('{id}/edit', [OrderController::class, 'edit'])->defaults('kind', $kind)->whereNumber('id')->name('edit');
            Route::put('{id}', [OrderController::class, 'update'])->defaults('kind', $kind)->whereNumber('id')->name('update');
            Route::delete('{id}', [OrderController::class, 'destroy'])->defaults('kind', $kind)->whereNumber('id')->name('destroy');
        });
    }
});

Route::middleware('auth')->prefix('reports')->name('reports.')->group(function () {
    Route::get('/', [ReportController::class, 'index'])->name('index');
    Route::get('{slug}', [ReportController::class, 'show'])->where('slug', '[a-z-]+')->name('show');
});

require __DIR__.'/auth.php';
