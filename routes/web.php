<?php

declare(strict_types=1);

use App\Http\Controllers\Alerts\SystemAlertController;
use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\Billing\ElectronicInvoiceController;
use App\Http\Controllers\Billing\InvoiceController;
use App\Http\Controllers\Billing\InvoiceReturnController;
use App\Http\Controllers\Billing\PaymentCatalogController;
use App\Http\Controllers\Billing\PaymentController;
use App\Http\Controllers\Billing\PdfShareLinkController;
use App\Http\Controllers\Billing\ReceivablesPayablesController;
use App\Http\Controllers\BranchContextController;
use App\Http\Controllers\Cash\CashRegisterController;
use App\Http\Controllers\Catalog\ProductCategoryController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Catalog\ServiceController;
use App\Http\Controllers\Clients\ClientController;
use App\Http\Controllers\Clients\DocumentLookupController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Fiscal\FiscalOverviewController;
use App\Http\Controllers\Imports\CsvImportController;
use App\Http\Controllers\Inventory\InventoryController;
use App\Http\Controllers\Inventory\KardexController;
use App\Http\Controllers\Inventory\StockTransferController;
use App\Http\Controllers\Pos\PosController;
use App\Http\Controllers\Purchases\PurchaseController;
use App\Http\Controllers\Settings\ActiveSessionController;
use App\Http\Controllers\Settings\AuditLogController;
use App\Http\Controllers\Settings\BackupController;
use App\Http\Controllers\Settings\BranchController;
use App\Http\Controllers\Settings\CompanySettingController;
use App\Http\Controllers\Settings\DocumentSeriesController;
use App\Http\Controllers\Settings\ElectronicInvoicingSettingsController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\TaxRateController;
use App\Http\Controllers\Settings\TwoFactorController;
use App\Http\Controllers\Settings\UserController;
use App\Http\Controllers\Suppliers\SupplierController;
use App\Http\Controllers\Workshop\EmployeeController;
use App\Http\Controllers\Workshop\MaintenanceKitController;
use App\Http\Controllers\Workshop\MechanicCommissionController;
use App\Http\Controllers\Workshop\ServiceOrderController;
use App\Http\Controllers\Workshop\ServiceOrderItemController;
use App\Http\Controllers\Workshop\ServiceOrderPhotoController;
use App\Http\Controllers\Workshop\ServiceReminderController;
use App\Http\Controllers\Workshop\VehicleController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', static function (Request $request): RedirectResponse {
    if ($request->user() !== null) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login');
})->name('home');

// Public temporary signed PDF download link (UUID + HMAC signature + revocation check -> 403) (CA-10-04)
Route::get('/shared-pdf/{uuid}', [PdfShareLinkController::class, 'download'])
    ->middleware(['signed', 'throttle:30,1'])
    ->name('shared-pdf.download');

Route::middleware(['auth', 'active', 'activity.timeout'])->group(function (): void {
    Route::get('/password/change', [ForcePasswordChangeController::class, 'edit'])
        ->name('password.force.edit');
    Route::put('/password/change', [ForcePasswordChangeController::class, 'update'])
        ->name('password.force.update');

    Route::middleware(['password.changed', 'branch.context', 'two-factor.enforced'])->group(function (): void {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::put('/branch-context', [BranchContextController::class, 'update'])->name('branch-context.update');

        // Header Alert Bell & Polling (excluded from inactivity session timeout — R-TECH-05 / CA-10-02)
        Route::get('/alerts/poll', [SystemAlertController::class, 'poll'])
            ->middleware(['permission:alerts.view'])
            ->name('alerts.poll');
        Route::post('/alerts/refresh', [SystemAlertController::class, 'refresh'])
            ->middleware(['branch.operational', 'permission:alerts.manage'])
            ->name('alerts.refresh');
        Route::post('/alerts/{systemAlert}/acknowledge', [SystemAlertController::class, 'acknowledge'])
            ->middleware(['branch.operational', 'permission:alerts.view'])
            ->name('alerts.acknowledge');

        // Mechanic Commissions Immutable Ledger Report (CA-10-03)
        Route::get('/commissions', [MechanicCommissionController::class, 'index'])
            ->middleware(['permission:commissions.view'])
            ->name('commissions.index');

        // Maintenance Reminders Inbox & WhatsApp Follow-Up (CA-10-04)
        Route::get('/reminders', [ServiceReminderController::class, 'index'])
            ->middleware(['permission:reminders.view'])
            ->name('reminders.index');
        Route::middleware(['branch.operational', 'permission:reminders.manage'])->group(function (): void {
            Route::post('/reminders', [ServiceReminderController::class, 'store'])->name('reminders.store');
            Route::post('/reminders/{serviceReminder}/sent', [ServiceReminderController::class, 'markSent'])->name('reminders.sent');
            Route::post('/reminders/{serviceReminder}/dismiss', [ServiceReminderController::class, 'dismiss'])->name('reminders.dismiss');
        });

        // Temporary Signed PDF Share Links (CA-10-04)
        Route::middleware(['branch.operational', 'permission:pdf_links.manage'])->group(function (): void {
            Route::post('/pdf-links', [PdfShareLinkController::class, 'store'])->name('pdf-links.store');
            Route::post('/pdf-links/{pdfShareLink}/revoke', [PdfShareLinkController::class, 'revoke'])->name('pdf-links.revoke');
        });

        // Read-only Fiscal View (general_admin and accountant; restricted to assigned branch if accountant has branch_id)
        Route::get('/fiscal/overview', FiscalOverviewController::class)
            ->middleware(['fiscal.access'])
            ->name('fiscal.overview');

        // Workshop Personnel / Mechanics (branch-isolated; operational writes require concrete branch)
        Route::get('/employees', [EmployeeController::class, 'index'])
            ->middleware(['permission:employees.view'])
            ->name('employees.index');
        Route::middleware(['permission:employees.manage', 'branch.operational'])->group(function (): void {
            Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
            Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
        });

        // Clients catalog (shared; operational writes require concrete branch; anonymize exclusive to general_admin)
        Route::get('/clients', [ClientController::class, 'index'])
            ->middleware(['permission:clients.view'])
            ->name('clients.index');
        Route::post('/clients/lookup-document', DocumentLookupController::class)
            ->middleware(['throttle:30,1'])
            ->name('clients.lookup-document');
        Route::middleware(['branch.operational'])->group(function (): void {
            Route::post('/clients', [ClientController::class, 'store'])
                ->middleware(['permission:clients.create'])
                ->name('clients.store');
            Route::put('/clients/{client}', [ClientController::class, 'update'])
                ->middleware(['permission:clients.update'])
                ->name('clients.update');
        });
        Route::post('/clients/{client}/anonymize', [ClientController::class, 'anonymize'])
            ->middleware(['permission:clients.anonymize'])
            ->name('clients.anonymize');

        // Bajaj 3-wheel Workshop Service Orders: Mobile Reception, Contingency, Inspection & Patio Control (Phase 06)
        Route::get('/service-orders', [ServiceOrderController::class, 'index'])
            ->middleware(['permission:service_orders.view'])
            ->name('service-orders.index');
        Route::get('/service-orders/reception', [ServiceOrderController::class, 'create'])
            ->middleware(['permission:service_orders.create'])
            ->name('service-orders.create');
        Route::get('/service-orders/lookup-vehicles', [ServiceOrderController::class, 'lookupVehicles'])
            ->middleware(['permission:service_orders.view'])
            ->name('service-orders.lookup-vehicles');
        Route::middleware(['branch.operational'])->group(function (): void {
            Route::post('/service-orders/quick-client', [ServiceOrderController::class, 'quickStoreClient'])
                ->middleware(['permission:clients.create'])
                ->name('service-orders.quick-client');
            Route::post('/service-orders/quick-vehicle', [ServiceOrderController::class, 'quickStoreVehicle'])
                ->middleware(['permission:vehicles.create'])
                ->name('service-orders.quick-vehicle');
            Route::post('/service-orders', [ServiceOrderController::class, 'store'])
                ->middleware(['permission:service_orders.create'])
                ->name('service-orders.store');
            Route::put('/service-orders/{serviceOrder}', [ServiceOrderController::class, 'update'])
                ->middleware(['permission:service_orders.update'])
                ->name('service-orders.update');
            Route::put('/service-orders/{serviceOrder}/inspection', [ServiceOrderController::class, 'updateInspection'])
                ->middleware(['permission:service_orders.update'])
                ->name('service-orders.inspection.update');
            Route::post('/service-orders/{serviceOrder}/transition', [ServiceOrderController::class, 'transition'])
                ->middleware(['permission:service_orders.transition|service_orders.cancel'])
                ->name('service-orders.transition');
            Route::post('/service-orders/{serviceOrder}/photos', [ServiceOrderPhotoController::class, 'store'])
                ->middleware(['permission:service_orders.update'])
                ->name('service-orders.photos.store');
            Route::delete('/service-orders/{serviceOrder}/photos/{photo}', [ServiceOrderPhotoController::class, 'destroy'])
                ->middleware(['permission:service_orders.update'])
                ->name('service-orders.photos.destroy');
            Route::post('/service-orders/{serviceOrder}/items', [ServiceOrderItemController::class, 'store'])
                ->middleware(['permission:service_orders.update'])
                ->name('service-orders.items.store');
            Route::put('/service-orders/{serviceOrder}/items/{item}', [ServiceOrderItemController::class, 'update'])
                ->middleware(['permission:service_orders.update'])
                ->name('service-orders.items.update');
            Route::patch('/service-orders/{serviceOrder}/items/{item}/approval', [ServiceOrderItemController::class, 'updateApproval'])
                ->middleware(['permission:service_orders.update'])
                ->name('service-orders.items.approval');
            Route::delete('/service-orders/{serviceOrder}/items/{item}', [ServiceOrderItemController::class, 'destroy'])
                ->middleware(['permission:service_orders.update'])
                ->name('service-orders.items.destroy');
            Route::post('/service-orders/{serviceOrder}/apply-kit', [ServiceOrderItemController::class, 'applyKit'])
                ->middleware(['permission:service_orders.update'])
                ->name('service-orders.apply-kit');
            Route::post('/service-orders/{serviceOrder}/settle', [ServiceOrderItemController::class, 'settle'])
                ->middleware(['permission:service_orders.settle'])
                ->name('service-orders.settle');
        });
        Route::get('/service-orders/{serviceOrder}', [ServiceOrderController::class, 'show'])
            ->middleware(['permission:service_orders.view'])
            ->name('service-orders.show');
        Route::get('/service-orders/{serviceOrder}/receipt-pdf', [ServiceOrderController::class, 'receiptPdf'])
            ->middleware(['permission:service_orders.view'])
            ->name('service-orders.receipt-pdf');
        Route::get('/service-orders/{serviceOrder}/photos/{photo}', [ServiceOrderPhotoController::class, 'show'])
            ->middleware(['permission:service_orders.view'])
            ->name('service-orders.photos.show');

        // Shared Bajaj Maintenance Kits (Phase 07)
        Route::get('/maintenance-kits', [MaintenanceKitController::class, 'index'])
            ->middleware(['permission:maintenance_kits.view'])
            ->name('maintenance-kits.index');
        Route::middleware(['branch.operational', 'permission:maintenance_kits.manage'])->group(function (): void {
            Route::post('/maintenance-kits', [MaintenanceKitController::class, 'store'])->name('maintenance-kits.store');
            Route::put('/maintenance-kits/{maintenanceKit}', [MaintenanceKitController::class, 'update'])->name('maintenance-kits.update');
        });

        // Branch-isolated Invoices, Internal Returns, POS, Payments, AR (CxC) & AP (CxP) (Phases 07 & 08A)
        Route::get('/pos', [PosController::class, 'index'])
            ->middleware(['permission:pos.use'])
            ->name('pos.index');
        Route::get('/pos/lookup', [PosController::class, 'lookup'])
            ->middleware(['permission:pos.use'])
            ->name('pos.lookup');
        Route::post('/pos/sales', [PosController::class, 'store'])
            ->middleware(['branch.operational', 'permission:pos.use'])
            ->name('pos.sales.store');

        Route::get('/invoices', [InvoiceController::class, 'index'])
            ->middleware(['permission:invoices.view'])
            ->name('invoices.index');
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])
            ->middleware(['permission:invoices.view'])
            ->name('invoices.show');
        Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])
            ->middleware(['permission:invoices.view'])
            ->name('invoices.pdf');
        Route::post('/invoices/{invoice}/returns', [InvoiceReturnController::class, 'store'])
            ->middleware(['branch.operational', 'permission:returns.create'])
            ->name('invoices.returns.store');
        Route::get('/invoices/{invoice}/electronic/xml', [ElectronicInvoiceController::class, 'downloadXml'])
            ->middleware(['permission:invoices.view'])
            ->name('invoices.electronic.xml');
        Route::get('/invoices/{invoice}/electronic/cdr', [ElectronicInvoiceController::class, 'downloadCdr'])
            ->middleware(['permission:invoices.view'])
            ->name('invoices.electronic.cdr');
        Route::middleware(['branch.operational'])->group(function (): void {
            Route::post('/invoices/{invoice}/electronic/resend', [ElectronicInvoiceController::class, 'resend'])
                ->middleware(['permission:electronic_invoicing.resend'])
                ->name('invoices.electronic.resend');
            Route::post('/invoices/{invoice}/electronic/credit-notes', [ElectronicInvoiceController::class, 'storeCreditNote'])
                ->middleware(['permission:electronic_invoicing.emit_notes'])
                ->name('invoices.electronic.credit-notes.store');
            Route::post('/invoices/{invoice}/electronic/debit-notes', [ElectronicInvoiceController::class, 'storeDebitNote'])
                ->middleware(['permission:electronic_invoicing.emit_notes'])
                ->name('invoices.electronic.debit-notes.store');
            Route::post('/invoices/{invoice}/electronic/void', [ElectronicInvoiceController::class, 'storeVoid'])
                ->middleware(['permission:electronic_invoicing.void'])
                ->name('invoices.electronic.void.store');
        });

        Route::get('/payments', [PaymentController::class, 'index'])
            ->middleware(['permission:payments.view'])
            ->name('payments.index');
        Route::middleware(['branch.operational'])->group(function (): void {
            Route::post('/payments/customer', [PaymentController::class, 'storeCustomer'])
                ->middleware(['permission:payments.create'])
                ->name('payments.customer.store');
            Route::post('/payments/supplier', [PaymentController::class, 'storeSupplier'])
                ->middleware(['permission:payables.pay'])
                ->name('payments.supplier.store');
            Route::post('/payments/{payment}/allocate', [PaymentController::class, 'allocate'])
                ->middleware(['permission:payments.create'])
                ->name('payments.allocate');
            Route::post('/payments/{payment}/void', [PaymentController::class, 'void'])
                ->middleware(['permission:payments.void'])
                ->name('payments.void');
        });

        Route::get('/accounts-receivable', [ReceivablesPayablesController::class, 'receivables'])
            ->middleware(['permission:receivables.view'])
            ->name('accounts-receivable.index');
        Route::get('/accounts-payable', [ReceivablesPayablesController::class, 'payables'])
            ->middleware(['permission:payables.view'])
            ->name('accounts-payable.index');

        // Branch-isolated Petty Cash Registers & Immutable Cash Movements (Phase 08B — CA-08B-01)
        Route::get('/cash-registers', [CashRegisterController::class, 'index'])
            ->middleware(['permission:cash_registers.view'])
            ->name('cash-registers.index');
        Route::middleware(['branch.operational'])->group(function (): void {
            Route::post('/cash-registers/open', [CashRegisterController::class, 'open'])
                ->middleware(['permission:cash_registers.open'])
                ->name('cash-registers.open');
            Route::post('/cash-registers/{cashRegister}/movements', [CashRegisterController::class, 'storeMovement'])
                ->middleware(['permission:cash_registers.manage_movements'])
                ->name('cash-registers.movements.store');
            Route::post('/cash-registers/{cashRegister}/close', [CashRegisterController::class, 'close'])
                ->middleware(['permission:cash_registers.close'])
                ->name('cash-registers.close');
            Route::post('/cash-registers/invoices/{invoice}/collect', [CashRegisterController::class, 'collectInvoice'])
                ->middleware(['permission:payments.create'])
                ->name('cash-registers.invoices.collect');
        });

        // Two-step CSV Importer (Preview -> Atomic All-or-Nothing Commit — Phase 08B — CA-08B-02)
        Route::get('/imports', [CsvImportController::class, 'index'])
            ->middleware(['permission:imports.execute'])
            ->name('imports.index');
        Route::get('/imports/templates/{entity}', [CsvImportController::class, 'template'])
            ->middleware(['permission:imports.execute'])
            ->name('imports.template');
        Route::middleware(['branch.operational', 'permission:imports.execute'])->group(function (): void {
            Route::post('/imports/preview', [CsvImportController::class, 'preview'])->name('imports.preview');
            Route::post('/imports/confirm', [CsvImportController::class, 'confirm'])->name('imports.confirm');
        });

        // Bajaj 3-wheel Mototaxis & Ownership History (shared; operational writes require concrete branch)
        Route::get('/vehicles', [VehicleController::class, 'index'])
            ->middleware(['permission:vehicles.view'])
            ->name('vehicles.index');
        Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])
            ->middleware(['permission:vehicles.view'])
            ->name('vehicles.show');
        Route::middleware(['branch.operational'])->group(function (): void {
            Route::post('/vehicles', [VehicleController::class, 'store'])
                ->middleware(['permission:vehicles.create'])
                ->name('vehicles.store');
            Route::put('/vehicles/{vehicle}', [VehicleController::class, 'update'])
                ->middleware(['permission:vehicles.update'])
                ->name('vehicles.update');
            Route::post('/vehicles/{vehicle}/transfer-owner', [VehicleController::class, 'transferOwner'])
                ->middleware(['permission:vehicles.transfer_owner'])
                ->name('vehicles.transfer-owner');
        });

        // Spare parts, categories, and branch price overrides (shared catalog + branch overrides; CA-04-01 / CA-04-03 / CA-04-04)
        Route::get('/products', [ProductController::class, 'index'])
            ->middleware(['permission:products.view'])
            ->name('products.index');
        Route::get('/products/lookup', [ProductController::class, 'lookup'])
            ->middleware(['permission:products.view'])
            ->name('products.lookup');
        Route::middleware(['branch.operational'])->group(function (): void {
            Route::post('/products', [ProductController::class, 'store'])
                ->middleware(['permission:products.manage'])
                ->name('products.store');
            Route::put('/products/{product}', [ProductController::class, 'update'])
                ->middleware(['permission:products.manage'])
                ->name('products.update');
            Route::patch('/products/{product}/prices', [ProductController::class, 'updatePrices'])
                ->middleware(['role:general_admin'])
                ->name('products.prices.update');
            Route::put('/products/{product}/branch-price', [ProductController::class, 'upsertBranchPrice'])
                ->middleware(['permission:branch_prices.manage'])
                ->name('products.branch-price.upsert');
            Route::delete('/products/{product}/branch-price', [ProductController::class, 'removeBranchPrice'])
                ->middleware(['permission:branch_prices.manage'])
                ->name('products.branch-price.destroy');

            Route::post('/product-categories', [ProductCategoryController::class, 'store'])
                ->middleware(['permission:products.manage'])
                ->name('product-categories.store');
            Route::put('/product-categories/{productCategory}', [ProductCategoryController::class, 'update'])
                ->middleware(['permission:products.manage'])
                ->name('product-categories.update');
        });

        // Workshop labor / services catalog and branch price overrides (SUNAT ZZ)
        Route::get('/services', [ServiceController::class, 'index'])
            ->middleware(['permission:services.view'])
            ->name('services.index');
        Route::middleware(['branch.operational'])->group(function (): void {
            Route::post('/services', [ServiceController::class, 'store'])
                ->middleware(['permission:services.manage'])
                ->name('services.store');
            Route::put('/services/{service}', [ServiceController::class, 'update'])
                ->middleware(['permission:services.manage'])
                ->name('services.update');
            Route::put('/services/{service}/branch-price', [ServiceController::class, 'upsertBranchPrice'])
                ->middleware(['permission:branch_prices.manage'])
                ->name('services.branch-price.upsert');
            Route::delete('/services/{service}/branch-price', [ServiceController::class, 'removeBranchPrice'])
                ->middleware(['permission:branch_prices.manage'])
                ->name('services.branch-price.destroy');
        });

        // Suppliers catalog (shared)
        Route::get('/suppliers', [SupplierController::class, 'index'])
            ->middleware(['permission:suppliers.view'])
            ->name('suppliers.index');
        Route::middleware(['branch.operational', 'permission:suppliers.manage'])->group(function (): void {
            Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
            Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        });

        // Branch-isolated Inventory, Immutable Kardex, Adjustments & Monthly Closures (R-INV-01..04)
        Route::get('/inventory', [InventoryController::class, 'index'])
            ->middleware(['permission:inventory.view'])
            ->name('inventory.index');
        Route::get('/inventory/kardex', [KardexController::class, 'index'])
            ->middleware(['permission:inventory.view'])
            ->name('inventory.kardex');
        Route::get('/inventory/transfers/{stockTransfer}/receipt', [StockTransferController::class, 'receipt'])
            ->middleware(['permission:inventory.view'])
            ->name('inventory.transfers.receipt');
        Route::middleware(['branch.operational'])->group(function (): void {
            Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])
                ->middleware(['permission:inventory.adjust'])
                ->name('inventory.adjust');
            Route::post('/inventory/transfers', [StockTransferController::class, 'store'])
                ->middleware(['permission:inventory.adjust'])
                ->name('inventory.transfers.store');
            Route::put('/inventory/stocks/{branchStock}', [InventoryController::class, 'updateStockSettings'])
                ->middleware(['permission:inventory.adjust'])
                ->name('inventory.stocks.update');
            Route::post('/inventory/closures', [InventoryController::class, 'closeMonth'])
                ->middleware(['permission:inventory.close_period'])
                ->name('inventory.closures.store');
        });

        // Branch-isolated Purchases & Purchase Price History (R-BR-01 / R-TAX-02)
        Route::get('/purchases', [PurchaseController::class, 'index'])
            ->middleware(['permission:purchases.view'])
            ->name('purchases.index');
        Route::get('/purchases/price-history/{product}', [PurchaseController::class, 'priceHistory'])
            ->middleware(['permission:purchases.view'])
            ->name('purchases.price-history');
        Route::middleware(['branch.operational', 'permission:purchases.create'])->group(function (): void {
            Route::post('/purchases', [PurchaseController::class, 'store'])->name('purchases.store');
            Route::post('/purchases/{purchase}/return-item', [PurchaseController::class, 'returnItem'])->name('purchases.return-item');
        });

        Route::prefix('settings')->name('settings.')->group(function (): void {
            Route::get('/document-series', [DocumentSeriesController::class, 'index'])
                ->middleware(['permission:document_series.view'])
                ->name('document-series.index');
            Route::middleware(['permission:document_series.manage', 'branch.operational'])->group(function (): void {
                Route::post('/document-series', [DocumentSeriesController::class, 'store'])->name('document-series.store');
                Route::put('/document-series/{documentSeries}', [DocumentSeriesController::class, 'update'])->name('document-series.update');
            });

            // Shared Payment Catalogs (banks, Yape/Plin accounts, payment terms — Phase 08A)
            Route::get('/payment-catalogs', [PaymentCatalogController::class, 'index'])
                ->middleware(['permission:payment_catalogs.view'])
                ->name('payment-catalogs.index');
            Route::middleware(['permission:payment_catalogs.manage', 'branch.operational'])->group(function (): void {
                Route::post('/payment-catalogs/banks', [PaymentCatalogController::class, 'storeBank'])->name('payment-catalogs.banks.store');
                Route::put('/payment-catalogs/banks/{bank}', [PaymentCatalogController::class, 'updateBank'])->name('payment-catalogs.banks.update');
                Route::post('/payment-catalogs/yape-accounts', [PaymentCatalogController::class, 'storeYapeAccount'])->name('payment-catalogs.yape.store');
                Route::put('/payment-catalogs/yape-accounts/{yapeAccount}', [PaymentCatalogController::class, 'updateYapeAccount'])->name('payment-catalogs.yape.update');
                Route::post('/payment-catalogs/payment-terms', [PaymentCatalogController::class, 'storePaymentTerm'])->name('payment-catalogs.terms.store');
                Route::put('/payment-catalogs/payment-terms/{paymentTerm}', [PaymentCatalogController::class, 'updatePaymentTerm'])->name('payment-catalogs.terms.update');
            });
            Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
            Route::put('/password', [PasswordController::class, 'update'])->name('password.update');

            Route::get('/two-factor', [TwoFactorController::class, 'edit'])->name('two-factor.edit');

            Route::get('/sessions', [ActiveSessionController::class, 'index'])->name('sessions.index');
            Route::delete('/sessions', [ActiveSessionController::class, 'destroyOthers'])->name('sessions.destroy-others');
            Route::delete('/sessions/{sessionId}', [ActiveSessionController::class, 'destroy'])->name('sessions.destroy');

            // User management (general_admin global; branch_manager scoped to own branch with anti-escalation)
            Route::middleware(['permission:users.view'])->group(function (): void {
                Route::get('/users', [UserController::class, 'index'])->name('users.index');
                Route::post('/users', [UserController::class, 'store'])->name('users.store');
                Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
                Route::patch('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status');
            });

            // Global Administration (exclusive to general_admin; allowed regardless of active branch view)
            Route::middleware(['can:manage-company-settings'])->group(function (): void {
                Route::get('/company', [CompanySettingController::class, 'edit'])->name('company.edit');
                Route::put('/company', [CompanySettingController::class, 'update'])->name('company.update');
                Route::post('/company/logo', [CompanySettingController::class, 'updateLogo'])->name('company.logo.update');
                Route::delete('/company/logo', [CompanySettingController::class, 'destroyLogo'])->name('company.logo.destroy');
            });

            Route::middleware(['can:manage-tax-rates'])->group(function (): void {
                Route::post('/tax-rates', [TaxRateController::class, 'store'])->name('tax-rates.store');
                Route::put('/tax-rates/{taxRate}', [TaxRateController::class, 'update'])->name('tax-rates.update');
            });

            Route::middleware(['can:manage-branches'])->group(function (): void {
                Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
                Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
                Route::put('/branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
            });

            Route::middleware(['can:view-audit-log'])->group(function (): void {
                Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
            });

            Route::middleware(['can:manage-backups'])->group(function (): void {
                Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
                Route::post('/backups/run', [BackupController::class, 'run'])->name('backups.run');
            });

            Route::middleware(['can:manage-electronic-invoicing'])->group(function (): void {
                Route::get('/electronic-invoicing', [ElectronicInvoicingSettingsController::class, 'edit'])
                    ->name('electronic-invoicing.edit');
                Route::post('/electronic-invoicing', [ElectronicInvoicingSettingsController::class, 'update'])
                    ->name('electronic-invoicing.update');
                Route::post('/electronic-invoicing/test-connection', [ElectronicInvoicingSettingsController::class, 'testConnection'])
                    ->name('electronic-invoicing.test-connection');
            });
        });
    });
});
