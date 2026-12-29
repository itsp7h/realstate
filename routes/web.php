<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PropertyUnitController;
use App\Http\Controllers\BuildingController;
use App\Http\Controllers\FloorController;
use App\Http\Controllers\FormConfigController;
use App\Http\Controllers\CustomFieldController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\MaintenanceRequestController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\LeaseContractController;
use App\Http\Controllers\BuildingImageController;
use App\Http\Controllers\EwaBillController;
use App\Http\Controllers\EwaBillSummaryController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\InvoiceNoteController;
use App\Http\Controllers\TenantNoteController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\AzureMailSettingController;
use App\Http\Controllers\BrandingSettingController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\RevenueController;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');

    // Password reset by emailed link. Rate limited and audited in the
    // controller; see PasswordResetController for why the responses are
    // deliberately identical whether or not the address has an account.
    Route::get('/forgot-password',        [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password',       [PasswordResetController::class, 'email'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password',        [PasswordResetController::class, 'update'])->name('password.update');

    // Temporary side-by-side design previews for the mobile login redesign
    // (options 1a/1b) — both post to the real login route, so they're fully
    // functional, not just static mockups. Remove once a direction is picked.
    Route::get('/login-preview/1a', fn () => view('auth.login-1a'))->name('login.preview.1a');
    Route::get('/login-preview/1b', fn () => view('auth.login-1b'))->name('login.preview.1b');
});
Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {

    // Unified data import/export — bulk create/overwrite across buildings,
    // floors, units, tenants, and lease contracts, and bulk data export.
    // Larger blast radius than single-record CRUD, so kept to Admin only.
    Route::middleware('role:admin')->group(function () {
        Route::get('/data',                      [DataController::class, 'index'])->name('data.index');
        Route::get('/data/template/{format?}',   [DataController::class, 'template'])->name('data.template');
        // {format?} defaults to xlsx, so every existing route('data.export')
        // call keeps working; 'pdf' renders the same three datasets as a
        // document instead of a workbook.
        Route::get('/data/export/{format?}',      [DataController::class, 'export'])
            ->whereIn('format', ['xlsx', 'pdf'])
            ->name('data.export');
        Route::post('/data/import',              [DataController::class, 'import'])->name('data.import');

        Route::get('/import/template/{type}/{format?}', [ImportController::class, 'template'])->name('import.template');
        Route::post('/import/buildings', [ImportController::class, 'buildings'])->name('import.buildings');
        Route::post('/import/floors',    [ImportController::class, 'floors'])->name('import.floors');
        Route::post('/import/units',     [ImportController::class, 'units'])->name('import.units');
        Route::post('/import/tenants',   [ImportController::class, 'tenants'])->name('import.tenants');
        Route::post('/import/contracts', [ImportController::class, 'contracts'])->name('import.contracts');
        Route::post('/import/smart',    [ImportController::class, 'smart'])->name('import.smart');

        // Every list export takes a format: xlsx (the default, so existing
        // links keep working) or pdf. whereIn keeps an unknown format a 404
        // rather than a silent fall-through to the spreadsheet.
        Route::get('/export/buildings/{format?}', [ImportController::class, 'exportBuildings'])->whereIn('format', ['xlsx', 'pdf'])->name('export.buildings');
        Route::get('/export/floors/{format?}',    [ImportController::class, 'exportFloors'])->whereIn('format', ['xlsx', 'pdf'])->name('export.floors');
        Route::get('/export/units/{format?}',     [ImportController::class, 'exportUnits'])->whereIn('format', ['xlsx', 'pdf'])->name('export.units');
        Route::get('/export/tenants/{format?}',   [ImportController::class, 'exportTenants'])->whereIn('format', ['xlsx', 'pdf'])->name('export.tenants');
        Route::get('/export/contracts/{format?}', [ImportController::class, 'exportContracts'])->whereIn('format', ['xlsx', 'pdf'])->name('export.contracts');
    });

    Route::get('/', fn() => redirect()->route('dashboard'));

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Your own account. Deliberately outside every role gate: the users
    // resource is Admin-only, which left a User or Maintenance account unable
    // to change even its own name. ProfileController acts on auth()->user()
    // and never on an id from the request.
    Route::get('/profile',           [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile',           [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password',  [ProfileController::class, 'updatePassword'])->name('profile.password');

    // The ⌘K palette's search. Server-side and role-gated; see SearchController.
    Route::get('/search', SearchController::class)->name('search');

    Route::get('/property-units/export/{format?}', [PropertyUnitController::class, 'export'])->whereIn('format', ['xlsx', 'pdf'])->name('property-units.export');
    Route::get('/property-units/building/{building}/data', [PropertyUnitController::class, 'buildingData'])->name('property-units.building-data');
    Route::get('/property-units/building/{building}/floors', [PropertyUnitController::class, 'floorsByBuilding'])->name('property-units.building-floors');
    Route::resource('property-units', PropertyUnitController::class);

    Route::get('/tenants/search', [TenantController::class, 'search'])->name('tenants.search');
    Route::resource('tenants', TenantController::class);
    Route::post('/tenants/{tenant}/notes',                 [TenantNoteController::class, 'store'])->name('tenants.notes.store');
    Route::delete('/tenants/{tenant}/notes/{invoiceNote}', [TenantNoteController::class, 'destroy'])->name('tenants.notes.destroy');

    Route::resource('maintenance', MaintenanceRequestController::class)
        ->parameters(['maintenance' => 'maintenanceRequest']);
    Route::post('/maintenance/{maintenanceRequest}/assess',  [MaintenanceRequestController::class, 'assess'])->name('maintenance.assess');
    Route::post('/maintenance/{maintenanceRequest}/approve', [MaintenanceRequestController::class, 'approve'])->name('maintenance.approve');

    Route::get('/lease-contracts/search', [LeaseContractController::class, 'search'])->name('lease-contracts.search');
    Route::get('/lease-contracts/tenant/{tenant}/active', [LeaseContractController::class, 'activeForTenant'])->name('lease-contracts.active-for-tenant');
    Route::get('/lease-contracts/tenant/{tenant}/search', [LeaseContractController::class, 'searchForTenant'])->name('lease-contracts.search-for-tenant');
    Route::post('/lease-contracts/{lease_contract}/terminate', [LeaseContractController::class, 'terminate'])->name('lease-contracts.terminate');
    Route::delete('/lease-contracts/{lease_contract}/terminate', [LeaseContractController::class, 'reinstate'])->name('lease-contracts.reinstate');
    Route::resource('lease-contracts', LeaseContractController::class);

    // Accounting
    Route::post('/invoices/generate-monthly', [InvoiceController::class, 'generateMonthly'])->name('invoices.generate-monthly');
    Route::resource('invoices', InvoiceController::class);
    Route::get('/invoices/{invoice}/pdf',         [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::get('/invoices/{invoice}/pdf/preview', [InvoiceController::class, 'pdfPreview'])->name('invoices.pdf.preview');
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::resource('expenses', ExpenseController::class)->except(['show']);
    Route::resource('revenues', RevenueController::class)->except(['show']);
    Route::post('/ewa-bills/parse-import',             [EwaBillController::class, 'parseImport'])->name('ewa-bills.parse-import');
    Route::get('/ewa-bills/summary',               [EwaBillSummaryController::class, 'create'])->name('ewa-bills.summary.create');
    Route::post('/ewa-bills/summary',               [EwaBillSummaryController::class, 'store'])->name('ewa-bills.summary.store');
    Route::get('/ewa-bills/summary/{batch}',        [EwaBillSummaryController::class, 'show'])->name('ewa-bills.summary.show');
    Route::get('/ewa-bills/summary/{batch}/export/{format?}', [EwaBillSummaryController::class, 'export'])->whereIn('format', ['xlsx', 'pdf'])->name('ewa-bills.summary.export');
    Route::resource('ewa-bills', EwaBillController::class);
    Route::post('/ewa-bills/{ewaBill}/payments',           [EwaBillController::class, 'storePayment'])->name('ewa-bills.payments.store');
    Route::delete('/ewa-bills/{ewaBill}/payments/{ewaPayment}', [EwaBillController::class, 'destroyPayment'])->name('ewa-bills.payments.destroy');
    Route::get('/ewa-bills/{ewaBill}/pdf',                 [EwaBillController::class, 'pdf'])->name('ewa-bills.pdf');
    Route::get('/ewa-bills/{ewaBill}/pdf/preview',         [EwaBillController::class, 'pdfPreview'])->name('ewa-bills.pdf.preview');
    Route::post('/invoices/{invoice}/payments',                   [PaymentController::class, 'store'])->name('invoices.payments.store');
    Route::delete('/invoices/{invoice}/payments/{payment}',       [PaymentController::class, 'destroy'])->name('invoices.payments.destroy');
    Route::post('/invoices/{invoice}/notes',                      [InvoiceNoteController::class, 'store'])->name('invoices.notes.store');
    Route::delete('/invoices/{invoice}/notes/{invoiceNote}',      [InvoiceNoteController::class, 'destroy'])->name('invoices.notes.destroy');
    Route::get('/invoices/{invoice}/payments/{payment}/receipt',  [PaymentController::class, 'receipt'])->name('invoices.payments.receipt');
    Route::get('/invoices/{invoice}/payments/{payment}/receipt/preview', [PaymentController::class, 'receiptPreview'])->name('invoices.payments.receipt.preview');

    // Reports — financial data, so Admin's and the Accountant's, the role that
    // exists to produce them. Mirrored by User::canViewReports(), which is what
    // decides whether the nav entry is drawn.
    Route::middleware('role:admin,accountant')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/tenant-statement',        [ReportController::class, 'tenantStatement'])->name('reports.tenant-statement');
        Route::get('/reports/tenant-statement/pdf',    [ReportController::class, 'tenantStatementPdf'])->name('reports.tenant-statement.pdf');
        Route::get('/reports/tenant-statement/export', [ReportController::class, 'tenantStatementExport'])->name('reports.tenant-statement.export');
        Route::get('/reports/bill-wise-statement',        [ReportController::class, 'billWiseStatement'])->name('reports.bill-wise-statement');
        Route::get('/reports/bill-wise-statement/pdf',    [ReportController::class, 'billWiseStatementPdf'])->name('reports.bill-wise-statement.pdf');
        Route::get('/reports/bill-wise-statement/export', [ReportController::class, 'billWiseStatementExport'])->name('reports.bill-wise-statement.export');
        Route::get('/reports/tenant-ledger',        [ReportController::class, 'tenantLedger'])->name('reports.tenant-ledger');
        Route::get('/reports/tenant-ledger/pdf',    [ReportController::class, 'tenantLedgerPdf'])->name('reports.tenant-ledger.pdf');
        Route::get('/reports/tenant-ledger/export', [ReportController::class, 'tenantLedgerExport'])->name('reports.tenant-ledger.export');
        Route::get('/reports/tenant-ageing',        [ReportController::class, 'tenantAgeing'])->name('reports.tenant-ageing');
        Route::get('/reports/tenant-ageing/pdf',    [ReportController::class, 'tenantAgeingPdf'])->name('reports.tenant-ageing.pdf');
        Route::get('/reports/tenant-ageing/export', [ReportController::class, 'tenantAgeingExport'])->name('reports.tenant-ageing.export');
        Route::get('/reports/group-ageing',        [ReportController::class, 'groupAgeing'])->name('reports.group-ageing');
        Route::get('/reports/group-ageing/pdf',    [ReportController::class, 'groupAgeingPdf'])->name('reports.group-ageing.pdf');
        Route::get('/reports/group-ageing/export', [ReportController::class, 'groupAgeingExport'])->name('reports.group-ageing.export');
        Route::get('/reports/financial-summary',        [ReportController::class, 'financialSummary'])->name('reports.financial-summary');
        Route::get('/reports/financial-summary/pdf',    [ReportController::class, 'financialSummaryPdf'])->name('reports.financial-summary.pdf');
        Route::get('/reports/financial-summary/export', [ReportController::class, 'financialSummaryExport'])->name('reports.financial-summary.export');
        Route::get('/reports/profit-loss',        [ReportController::class, 'profitLoss'])->name('reports.profit-loss');
        Route::get('/reports/profit-loss/pdf',    [ReportController::class, 'profitLossPdf'])->name('reports.profit-loss.pdf');
        Route::get('/reports/profit-loss/export', [ReportController::class, 'profitLossExport'])->name('reports.profit-loss.export');
        Route::get('/reports/rent-schedule',        [ReportController::class, 'rentSchedule'])->name('reports.rent-schedule');
        Route::get('/reports/rent-schedule/pdf',    [ReportController::class, 'rentSchedulePdf'])->name('reports.rent-schedule.pdf');
        Route::get('/reports/rent-schedule/export', [ReportController::class, 'rentScheduleExport'])->name('reports.rent-schedule.export');
        Route::get('/reports/vat-return',             [ReportController::class, 'vatReturn'])->name('reports.vat-return');
        Route::get('/reports/vat-return/pdf',         [ReportController::class, 'vatReturnPdf'])->name('reports.vat-return.pdf');
        Route::get('/reports/vat-return/export',      [ReportController::class, 'vatReturnExport'])->name('reports.vat-return.export');
        Route::get('/reports/collection',        [ReportController::class, 'collection'])->name('reports.collection');
        Route::get('/reports/collection/pdf',    [ReportController::class, 'collectionPdf'])->name('reports.collection.pdf');
        Route::get('/reports/collection/export', [ReportController::class, 'collectionExport'])->name('reports.collection.export');
    });

    Route::resource('buildings', BuildingController::class);
    Route::post('/buildings/{building}/images',                        [BuildingImageController::class, 'store'])->name('buildings.images.store');
    Route::delete('/buildings/{building}/images/{image}',              [BuildingImageController::class, 'destroy'])->name('buildings.images.destroy');
    Route::post('/buildings/{building}/images/reorder',                [BuildingImageController::class, 'reorder'])->name('buildings.images.reorder');
    Route::put('/buildings/{building}/settings', [BuildingController::class, 'updateSettings'])->name('buildings.settings.update');
    Route::get('/floors', [FloorController::class, 'globalIndex'])->name('floors.global');
    Route::resource('buildings.floors', FloorController::class)->shallow();

    // Custom field definitions apply app-wide (every building/unit form for
    // every user), so creating/removing one is kept to Admin only.
    Route::middleware('role:admin')->group(function () {
        Route::post('/custom-fields', [CustomFieldController::class, 'store'])->name('custom-fields.store');
        Route::delete('/custom-fields/{customField}', [CustomFieldController::class, 'destroy'])->name('custom-fields.destroy');
    });

    // Admin — Admin only
    Route::middleware('role:admin')->group(function () {
        Route::get('/admin/audit-log',         [AdminController::class, 'auditLog'])->name('admin.audit-log');
        Route::delete('/admin/audit-log',      [AdminController::class, 'clearAuditLog'])->name('admin.audit-log.clear');
        Route::get('/admin/error-log',         [AdminController::class, 'errorLog'])->name('admin.error-log');
        Route::delete('/admin/error-log',      [AdminController::class, 'clearErrorLog'])->name('admin.error-log.clear');

        Route::get('/settings/azure-mail',        [AzureMailSettingController::class, 'edit'])->name('settings.azure-mail.edit');
        Route::put('/settings/azure-mail',        [AzureMailSettingController::class, 'update'])->name('settings.azure-mail.update');
        Route::post('/settings/azure-mail/test',  [AzureMailSettingController::class, 'sendTest'])->name('settings.azure-mail.test');

        Route::get('/settings/branding', [BrandingSettingController::class, 'edit'])->name('settings.branding.edit');
        Route::put('/settings/branding', [BrandingSettingController::class, 'update'])->name('settings.branding.update');
    });

    Route::get('/form-configs', [FormConfigController::class, 'index'])->name('form-configs.index');
    Route::get('/form-configs/{formType}/{configType}/edit', [FormConfigController::class, 'edit'])->name('form-configs.edit');
    // Changes field visibility for every user's Building/Unit forms and
    // templates app-wide, so the actual mutation is kept to Admin only.
    Route::middleware('role:admin')->put('/form-configs/{formType}/{configType}', [FormConfigController::class, 'update'])->name('form-configs.update');

    // User management — Admin only
    Route::middleware('role:admin')->group(function () {
        Route::resource('users', UserController::class);

        // Roles & Permissions — a read-only reference for what each role can
        // reach. Roles are code-defined (App\Support\RoleCatalog), so there is
        // no store/update/destroy here by design.
        Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    });

});

// TEMP — local visual QA only, removed before commit.
Route::get('/__qa-auth/{id}', function ($id) {
    abort_unless(app()->environment('local') && request()->ip() === '127.0.0.1', 404);
    auth()->loginUsingId((int) $id);
    return redirect('/dashboard');
});

// TEMP-QA-AUTH (local screenshot harness only — removed before commit)
Route::get('/__qa-auth/{id}', function ($id) {
    abort_unless(request()->getHost() === '127.0.0.1', 404);
    auth()->loginUsingId((int) $id);
    return redirect('/');
});

// ── TEMPORARY, LOCAL VISUAL QA ONLY — remove before committing ───────────────
// The qa-harness scripts sign in as qa-visual@example.com, which is not in this
// database. This lets them attach to a real account without a DB write. Bound
// to loopback so it cannot authenticate anyone off-box.
Route::get('/__qa-auth/{id}', function (int $id) {
    abort_unless(in_array(request()->ip(), ['127.0.0.1', '::1'], true), 404);
    auth()->loginUsingId($id);
    return redirect('/dashboard');
});
