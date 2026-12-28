<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\DemoRequestController;
use App\Http\Controllers\Finance as FinanceModule;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\LeaseController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\MyRepairRequestController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\RecordImportController;
use App\Http\Controllers\RepairRequestController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\ServiceCatalogController;
use App\Http\Controllers\ServiceTeamController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\WorkOrderController;
use App\Models\ServiceCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('welcome', ['serviceOptions' => ServiceCatalog::requestOptions()]))->name('home');
foreach (['services', 'property-management', 'maintenance-plans', 'how-it-works', 'about', 'faq', 'contact'] as $page) {
    Route::get('/'.$page, fn () => Inertia::render('welcome', ['publicPage' => $page, 'serviceOptions' => ServiceCatalog::requestOptions()]))->name('public.'.$page);
}
Route::post('/repair-requests', [RepairRequestController::class, 'store'])->middleware('throttle:5,1')->name('repair-requests.store');
Route::get('/repair-requests', [RepairRequestController::class, 'index'])->middleware('auth')->name('repair-requests.index');
Route::get('/repair-requests/{repairRequest}/photo', [RepairRequestController::class, 'photo'])->middleware('auth')->name('repair-requests.photo');
Route::post('/repair-requests/{repairRequest}/convert', [RepairRequestController::class, 'convert'])->middleware('auth')->name('repair-requests.convert');
Route::post('/demo-requests', [DemoRequestController::class, 'store'])->middleware('throttle:5,1')->name('demo-inquiries.store');

Route::middleware('auth')->group(function () {
    Route::get('myaccount', [AccountController::class, 'show'])->name('account.show');
    Route::prefix('my-requests')->name('my-requests.')->group(function () {
        Route::get('/', [MyRepairRequestController::class, 'index'])->name('index');
        Route::post('/', [MyRepairRequestController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('{repairRequest}/photo', [MyRepairRequestController::class, 'photo'])->name('photo');
    });
    Route::get('demo-requests/create', [DemoRequestController::class, 'create'])->name('demo-requests.create');
    Route::post('demo-requests/admin', [DemoRequestController::class, 'adminStore'])->name('demo-requests.store');
    Route::get('demo-requests/{demoRequest}/edit', [DemoRequestController::class, 'edit'])->name('demo-requests.edit');
    Route::delete('demo-requests/{demoRequest}', [DemoRequestController::class, 'destroy'])->name('demo-requests.destroy');
    Route::patch('demo-requests/{demoRequest}/restore', [DemoRequestController::class, 'restore'])->withTrashed()->name('demo-requests.restore');
    Route::get('demo-requests', [DemoRequestController::class, 'index'])->name('demo-requests.index');
    Route::get('demo-requests/{demoRequest}', [DemoRequestController::class, 'show'])->name('demo-requests.show');
    Route::put('demo-requests/{demoRequest}', [DemoRequestController::class, 'update'])->name('demo-requests.update');
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::resource('properties', PropertyController::class);
    Route::resource('units', UnitController::class);
    foreach (['tenants', 'service-team', 'service-list'] as $module) {
        Route::post($module.'/import', [RecordImportController::class, 'store'])->defaults('module', $module)->middleware('throttle:10,1')->name($module.'.import');
        Route::get($module.'/import-template', [RecordImportController::class, 'template'])->defaults('module', $module)->name($module.'.import-template');
    }
    Route::resource('tenants', TenantController::class);
    Route::resource('leases', LeaseController::class);
    Route::resource('maintenance', MaintenanceController::class);
    Route::resource('work-orders', WorkOrderController::class);
    Route::resource('service-team', ServiceTeamController::class);
    Route::resource('service-list', ServiceCatalogController::class);
    Route::resource('inventory', InventoryController::class);
    Route::prefix('sales')->name('sales.')->group(function () {
        Route::get('/', [SalesController::class, 'index'])->name('index');
        Route::get('customers', [SalesController::class, 'customers'])->name('customers.index');
        Route::get('customers/create', [SalesController::class, 'customerCreate'])->name('customers.create');
        Route::post('customers', [SalesController::class, 'customerStore'])->name('customers.store');
        Route::post('customers/quick', [SalesController::class, 'customerQuickStore'])->name('customers.quick');
        Route::get('customers/{customer}', [SalesController::class, 'customerShow'])->name('customers.show');
        Route::get('customers/{customer}/edit', [SalesController::class, 'customerEdit'])->name('customers.edit');
        Route::put('customers/{customer}', [SalesController::class, 'customerUpdate'])->name('customers.update');
        Route::delete('customers/{customer}', [SalesController::class, 'customerDestroy'])->name('customers.destroy');

        Route::get('leads', [SalesController::class, 'leads'])->name('leads.index');
        Route::get('leads/create', [SalesController::class, 'leadCreate'])->name('leads.create');
        Route::post('leads', [SalesController::class, 'leadStore'])->name('leads.store');
        Route::get('leads/{lead}', [SalesController::class, 'leadShow'])->name('leads.show');
        Route::get('leads/{lead}/edit', [SalesController::class, 'leadEdit'])->name('leads.edit');
        Route::put('leads/{lead}', [SalesController::class, 'leadUpdate'])->name('leads.update');
        Route::delete('leads/{lead}', [SalesController::class, 'leadDestroy'])->name('leads.destroy');
        Route::post('leads/{lead}/create-job', [SalesController::class, 'createJobFromLead'])->name('leads.create-job');

        Route::get('jobs', [SalesController::class, 'jobs'])->name('jobs.index');
        Route::get('jobs/create', [SalesController::class, 'jobCreate'])->name('jobs.create');
        Route::post('jobs', [SalesController::class, 'jobStore'])->name('jobs.store');
        Route::get('jobs/{job}', [SalesController::class, 'jobShow'])->name('jobs.show');
        Route::get('jobs/{job}/edit', [SalesController::class, 'jobEdit'])->name('jobs.edit');
        Route::put('jobs/{job}', [SalesController::class, 'jobUpdate'])->name('jobs.update');
        Route::delete('jobs/{job}', [SalesController::class, 'jobDestroy'])->name('jobs.destroy');
        Route::post('jobs/{job}/work-orders', [SalesController::class, 'createWorkOrder'])->name('jobs.work-orders.store');
        Route::post('jobs/{job}/materials', [SalesController::class, 'addMaterial'])->name('jobs.materials.store');
        Route::post('jobs/{job}/labor', [SalesController::class, 'addLabor'])->name('jobs.labors.store');
        Route::get('invoices/{finance}/payments/create', [SalesController::class, 'paymentCreate'])->name('invoices.payments.create');
        Route::post('invoices/{finance}/payments', [SalesController::class, 'recordPayment'])->name('invoices.payments.store');
        Route::get('payments/{payment}/receipt', [SalesController::class, 'receipt'])->name('payments.receipt');
    });
    // Finance module: Invoices, Quotations, Print & Overview
    Route::prefix('finance')->name('finance.')->group(function () {
        // Invoices CRUD
        Route::get('invoices', [FinanceController::class, 'invoicesIndex'])->name('invoices.index');
        Route::get('invoices/create', [FinanceController::class, 'createInvoice'])->name('invoices.create');
        Route::post('invoices', [FinanceController::class, 'storeInvoice'])->name('invoices.store');
        Route::get('invoices/{finance}', [FinanceController::class, 'showInvoice'])->name('invoices.show');
        Route::get('invoices/{finance}/edit', [FinanceController::class, 'editInvoice'])->name('invoices.edit');
        Route::put('invoices/{finance}', [FinanceController::class, 'updateInvoice'])->name('invoices.update');
        Route::delete('invoices/{finance}', [FinanceController::class, 'destroyInvoice'])->name('invoices.destroy');

        // Quotations CRUD
        Route::get('quotations', [FinanceController::class, 'quotationsIndex'])->name('quotations.index');
        Route::get('quotations/create', [FinanceController::class, 'createQuote'])->name('quotations.create');
        Route::post('quotations', [FinanceController::class, 'storeQuote'])->name('quotations.store');
        Route::get('quotations/{finance}', [FinanceController::class, 'showQuote'])->name('quotations.show');
        Route::get('quotations/{finance}/edit', [FinanceController::class, 'editQuote'])->name('quotations.edit');
        Route::put('quotations/{finance}', [FinanceController::class, 'updateQuote'])->name('quotations.update');
        Route::post('quotations/{finance}/convert', [FinanceController::class, 'convertQuote'])->name('quotations.convert');
        Route::delete('quotations/{finance}', [FinanceController::class, 'destroyQuote'])->name('quotations.destroy');

        // Money in: customer payments and rent. Money out: expenses, commissions, payroll, owner payouts.
        Route::resource('payments', FinanceModule\PaymentController::class);
        Route::resource('expenses', FinanceModule\ExpenseController::class);
        Route::resource('commissions', FinanceModule\TechnicianPayoutController::class);
        Route::post('commissions/{commission}/pay', [FinanceModule\TechnicianPayoutController::class, 'pay'])->name('commissions.pay');
        Route::post('payroll/generate', [FinanceModule\PayrollController::class, 'generate'])->name('payroll.generate');
        Route::resource('payroll', FinanceModule\PayrollController::class)->parameters(['payroll' => 'payroll']);
        Route::post('payroll/{payroll}/pay', [FinanceModule\PayrollController::class, 'pay'])->name('payroll.pay');
        Route::resource('rent', FinanceModule\RentCollectionController::class)->parameters(['rent' => 'rent']);
        Route::resource('property-expenses', FinanceModule\PropertyExpenseController::class);
        Route::resource('owner-payouts', FinanceModule\OwnerPayoutController::class);

        // Connected views: job profitability, technician earnings, owner statements.
        Route::get('jobs', [FinanceModule\JobFinanceController::class, 'index'])->name('jobs.index');
        Route::get('jobs/{job}', [FinanceModule\JobFinanceController::class, 'show'])->name('jobs.show');
        Route::get('technicians', [FinanceModule\TechnicianFinanceController::class, 'index'])->name('technicians.index');
        Route::get('technicians/{technician}', [FinanceModule\TechnicianFinanceController::class, 'show'])->name('technicians.show');
        Route::put('technicians/{technician}', [FinanceModule\TechnicianFinanceController::class, 'update'])->name('technicians.update');
        Route::get('owners', [FinanceModule\OwnerController::class, 'index'])->name('owners.index');
        Route::get('owners/{owner}', [FinanceModule\OwnerController::class, 'show'])->name('owners.show');
        Route::get('owners/{owner}/print', [FinanceModule\OwnerController::class, 'print'])->name('owners.print');
        Route::put('owners/{owner}', [FinanceModule\OwnerController::class, 'update'])->name('owners.update');

        // Accounting
        Route::get('ledger', [FinanceModule\LedgerController::class, 'index'])->name('ledger.index');
        Route::get('reports', [FinanceModule\ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/{report}/export', [FinanceModule\ReportController::class, 'export'])->name('reports.export');
        Route::get('settings', [FinanceModule\SettingsController::class, 'index'])->name('settings.index');
        Route::put('settings', [FinanceModule\SettingsController::class, 'update'])->name('settings.update');

        // Direct compatibility routes for user links
        Route::get('create/invoice', [FinanceController::class, 'createInvoice'])->name('create.invoice');
        Route::get('create/quote', [FinanceController::class, 'createQuote'])->name('create.quote');
        Route::get('{finance}/print', [FinanceController::class, 'print'])->name('print');
    });
    // Finance Reports hub (keeps the finance.index name). /finance is kept as a redirect for old links.
    Route::get('finance-report', [FinanceController::class, 'index'])->name('finance.index');
    Route::get('finance', fn (Request $request) => redirect()->route('finance.index', $request->query()))->name('finance.legacy');
    Route::resource('finance', FinanceController::class)->except(['index']);
    Route::get('reports', [ReportsController::class, 'index'])->name('reports.index');
    Route::get('reports/sales', [ReportsController::class, 'sales'])->name('reports.sales.index');
    Route::get('reports/sales/export', [ReportsController::class, 'exportSales'])->name('reports.sales.export.show');
    Route::get('reports/leads', [ReportsController::class, 'leads'])->name('reports.leads.index');
    Route::get('reports/leads/export', [ReportsController::class, 'exportLeads'])->name('reports.leads.export.show');
    Route::get('reports/unpaid-invoices', [ReportsController::class, 'unpaidInvoices'])->name('reports.unpaid-invoices.index');
    Route::get('reports/unpaid-invoices/export', [ReportsController::class, 'exportUnpaidInvoices'])->name('reports.unpaid-invoices.export.show');
    Route::get('reports/quotations', [ReportsController::class, 'quotations'])->name('reports.quotations.index');
    Route::get('reports/quotations/export', [ReportsController::class, 'exportQuotations'])->name('reports.quotations.export.show');
    // Named *.show so EnforceAccess treats the download as a view action (reports.view).
    Route::get('reports/download', [ReportsController::class, 'export'])->name('reports.download.show');
});

require __DIR__.'/settings.php';
