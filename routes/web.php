<?php

use App\Http\Controllers\Admin\CaseController as AdminCase;
use App\Http\Controllers\Admin\CheckController as AdminCheck;
use App\Http\Controllers\Admin\DashboardController as AdminDashboard;
use App\Http\Controllers\Admin\ReportController as AdminReport;
use App\Http\Controllers\Admin\SettingController as AdminSetting;
use App\Http\Controllers\Admin\UserController as AdminUser;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\HrmsController;
use App\Http\Controllers\Candidate\UploadController;
use App\Http\Controllers\Client\CaseController as ClientCase;
use App\Http\Controllers\Client\DashboardController as ClientDashboard;
use App\Http\Controllers\Client\ProfileController as ClientProfile;
use App\Http\Controllers\Client\ReportController as ClientReport;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EscalationController;
use App\Http\Controllers\ReportDownloadController;
use App\Http\Controllers\TrackingController;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ClientMiddleware;
use Illuminate\Support\Facades\Route;

// Root redirect (Route::redirect is route:cache-safe — no closure)
Route::redirect('/', '/login');

// ── Guest auth routes ─────────────────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showClientLogin'])->name('login');
    Route::get('/admin/login', [LoginController::class, 'showAdminLogin'])->name('admin.login');
    Route::get('/forgot-password', [PasswordController::class, 'showForgot'])->name('password.request');
    Route::get('/reset-password/{token}', [PasswordController::class, 'showReset'])->name('password.reset');

    // Rate-limited POST routes
    Route::post('/login', [LoginController::class, 'clientLogin'])->name('login.post')->middleware('throttle:login');
    Route::post('/admin/login', [LoginController::class, 'adminLogin'])->name('admin.login.post')->middleware('throttle:login');
    Route::post('/forgot-password', [PasswordController::class, 'sendReset'])->name('password.email')->middleware('throttle:password-reset');
    Route::post('/reset-password', [PasswordController::class, 'reset'])->name('password.update')->middleware('throttle:password-reset');
});

Route::post('/logout', [LoginController::class, 'logout'])->name('logout')->middleware('auth');

// Force password reset (authenticated but not yet changed password)
Route::middleware('auth')->group(function () {
    Route::get('/set-password', [PasswordController::class, 'showSetPassword'])->name('password.set');
    Route::post('/set-password', [PasswordController::class, 'setPassword'])->name('password.set.post');
});

// ── Admin routes ──────────────────────────────────────────────────────────────
Route::middleware(['auth', AdminMiddleware::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboard::class, 'index'])->name('dashboard');
    Route::get('/history', [\App\Http\Controllers\Admin\HistoryController::class, 'index'])->name('history.index');

    // Mail Inbox (Email-to-Case)
    Route::get('/mail-inbox', [\App\Http\Controllers\Admin\MailInboxController::class, 'index'])->name('mail-inbox.index');
    Route::post('/mail-inbox/accounts', [\App\Http\Controllers\Admin\MailInboxController::class, 'storeAccount'])->name('mail-inbox.accounts.store');
    Route::delete('/mail-inbox/accounts/{account}', [\App\Http\Controllers\Admin\MailInboxController::class, 'destroyAccount'])->name('mail-inbox.accounts.destroy');
    Route::post('/mail-inbox/sync', [\App\Http\Controllers\Admin\MailInboxController::class, 'sync'])->name('mail-inbox.sync');
    Route::get('/mail-inbox/{draft}', [\App\Http\Controllers\Admin\MailInboxController::class, 'show'])->name('mail-inbox.show');
    Route::get('/mail-inbox/{draft}/attachments/{index}', [\App\Http\Controllers\Admin\MailInboxController::class, 'downloadAttachment'])->name('mail-inbox.attachment');
    Route::post('/mail-inbox/{draft}/convert', [\App\Http\Controllers\Admin\MailInboxController::class, 'convert'])->name('mail-inbox.convert');
    Route::post('/mail-inbox/{draft}/ignore', [\App\Http\Controllers\Admin\MailInboxController::class, 'ignore'])->name('mail-inbox.ignore');
    Route::post('/mail-inbox/{draft}/reopen', [\App\Http\Controllers\Admin\MailInboxController::class, 'reopen'])->name('mail-inbox.reopen');
    Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('/billing/invoices', [BillingController::class, 'invoice'])->name('billing.invoice');
    Route::put('/billing/invoices/{invoice}', [BillingController::class, 'updateInvoice'])->name('billing.invoice.update');
    Route::post('/billing/invoices/{invoice}/approve', [BillingController::class, 'approve'])->name('billing.approve');
    Route::put('/billing/organizations/{organization}/package', [BillingController::class, 'updatePackage'])->name('billing.package.update');
    Route::post('/billing/invoices/{invoice}/payments', [BillingController::class, 'payment'])->name('billing.payment');

    // Client Escalations Inbox
    Route::get('/escalations', [EscalationController::class, 'adminIndex'])->name('escalations.index');
    Route::patch('/escalations/{escalation}/status', [EscalationController::class, 'updateStatus'])->name('escalations.status');

    // Case management
    Route::get('/cases', [AdminCase::class, 'index'])->name('cases.index');
    Route::get('/cases/create', [AdminCase::class, 'create'])->name('cases.create');
    Route::post('/cases', [AdminCase::class, 'store'])->name('cases.store');
    Route::post('/cases/bulk', [AdminCase::class, 'bulkStore'])->name('cases.bulk');
    Route::post('/cases/bulk/analyze', [AdminCase::class, 'analyzeBulkFile'])->name('cases.bulk.analyze');
    Route::post('/cases/bulk-report', [AdminCase::class, 'bulkDownload'])->name('cases.bulk-report');
    Route::post('/cases/bulk-delete', [AdminCase::class, 'bulkDestroy'])->name('cases.bulk-delete');
    Route::delete('/cases/import-batches/{batch}', [AdminCase::class, 'destroyImportBatch'])->name('cases.batches.destroy');
    Route::patch('/cases/import-batches/{batch}/pricing', [AdminCase::class, 'updateBatchPricing'])->name('cases.batches.pricing');
    Route::get('/cases/{case}', [AdminCase::class, 'show'])->name('cases.show');
    Route::patch('/cases/{case}/pricing', [AdminCase::class, 'updatePricing'])->name('cases.pricing');
    Route::delete('/cases/{case}', [AdminCase::class, 'destroy'])->name('cases.destroy');
    Route::get('/cases/{case}/report', [AdminCase::class, 'report'])->name('cases.report');
    Route::post('/cases/{case}/email-report', [AdminCase::class, 'emailReport'])->name('cases.email-report');
    Route::patch('/cases/{case}/candidate', [AdminCase::class, 'updateCandidate'])->name('cases.candidate.update');
    Route::post('/cases/{case}/checks', [AdminCase::class, 'addCheck'])->name('cases.checks.store');
    Route::delete('/cases/{case}/checks/{check}', [AdminCase::class, 'destroyCheck'])->name('cases.checks.destroy');
    Route::patch('/cases/{case}/checks/{check}', [AdminCase::class, 'updateCheck'])->name('cases.checks.update');
    Route::patch('/cases/{case}/checks/{check}/quick-status', [AdminCase::class, 'quickStatus'])->name('cases.checks.quick-status');
    Route::put('/cases/{case}/checks/{check}/schema', [AdminCase::class, 'updateCheckSchema'])->name('cases.checks.schema');
    Route::patch('/cases/{case}/status', [AdminCase::class, 'updateStatus'])->name('cases.status');
    Route::post('/cases/{case}/resend-link', [AdminCase::class, 'resendLink'])->name('cases.resend-link');
    Route::post('/cases/{case}/checks/{check}/insufficiency', [AdminCase::class, 'triggerInsufficiency'])->name('cases.checks.insufficiency');

    // Global Check Fields Customization
    Route::get('/checks', [AdminCheck::class, 'index'])->name('checks.index');
    Route::put('/checks/{check}', [AdminCheck::class, 'update'])->name('checks.update');

    // Email / SMTP Settings
    Route::get('/settings/email', [AdminSetting::class, 'email'])->name('settings.email');
    Route::post('/settings/email', [AdminSetting::class, 'updateEmail'])->name('settings.email.update');
    Route::post('/settings/email/test', [AdminSetting::class, 'testEmail'])->name('settings.email.test');

    // User management
    Route::get('/users', [AdminUser::class, 'index'])->name('users.index');
    Route::get('/users/create', [AdminUser::class, 'create'])->name('users.create');
    Route::post('/users', [AdminUser::class, 'store'])->name('users.store');
    Route::patch('/users/{user}/toggle-status', [AdminUser::class, 'toggleStatus'])->name('users.toggle-status');
    Route::delete('/users/{user}', [AdminUser::class, 'destroy'])->name('users.destroy');

    // MIS Reports
    Route::get('/reports/mis', [AdminReport::class, 'mis'])->name('reports.mis');
    Route::patch('/reports/cases/{case}/start-date', [AdminReport::class, 'updateCaseDate'])->name('reports.case.start-date');
});

// ── Client routes ─────────────────────────────────────────────────────────────
Route::middleware(['auth', ClientMiddleware::class])->prefix('client')->name('client.')->group(function () {
    Route::get('/dashboard', [ClientDashboard::class, 'index'])->name('dashboard');
    Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
    Route::get('/support', [EscalationController::class, 'clientIndex'])->name('support.index');
    Route::post('/support/escalations', [EscalationController::class, 'store'])->name('support.store');
    Route::get('/integrations/hrms', [HrmsController::class, 'settings'])->name('hrms.settings');
    Route::post('/integrations/hrms/preview', [HrmsController::class, 'preview'])->name('hrms.preview');
    Route::post('/integrations/hrms/selected', [HrmsController::class, 'selected'])->name('hrms.selected');
    Route::post('/integrations/hrms/key', [HrmsController::class, 'rotate'])->name('hrms.rotate');
    Route::delete('/integrations/hrms/key', [HrmsController::class, 'revoke'])->name('hrms.revoke');

    Route::get('/cases', [ClientCase::class, 'index'])->name('cases.index');
    Route::get('/cases/create', [ClientCase::class, 'create'])->name('cases.create');
    Route::post('/cases', [ClientCase::class, 'store'])->name('cases.store');
    Route::post('/cases/bulk', [ClientCase::class, 'bulkStore'])->name('cases.bulk');
    Route::post('/cases/bulk-report', [ClientCase::class, 'bulkDownload'])->name('cases.bulk-report');
    Route::get('/cases/{case}', [ClientCase::class, 'show'])->name('cases.show');
    Route::delete('/cases/{case}', [ClientCase::class, 'destroy'])->name('cases.destroy');
    Route::get('/cases/{case}/report', [ClientCase::class, 'report'])->name('cases.report');
    Route::patch('/cases/{case}/candidate', [ClientCase::class, 'updateCandidate'])->name('cases.candidate.update');
    Route::post('/cases/{case}/resend-link', [ClientCase::class, 'resendLink'])->name('cases.resend-link');
    Route::post('/cases/{case}/checks/{check}/documents', [ClientCase::class, 'uploadCheckDocuments'])->name('cases.checks.documents');
    Route::put('/cases/{case}/checks/{check}/schema', [ClientCase::class, 'updateCheckSchema'])->name('cases.checks.schema');
    Route::patch('/cases/{case}/checks/{check}/details', [ClientCase::class, 'updateCheckDetails'])->name('cases.checks.details');

    // Company profile
    Route::get('/profile', [ClientProfile::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ClientProfile::class, 'update'])->name('profile.update');

    // MIS Report
    Route::get('/reports/mis', [ClientReport::class, 'mis'])->name('reports.mis');
});

// ── Document serving & removal (auth required) ───────────────────────────────
Route::get('/reports/downloads/{download}/parts/{part}', [ReportDownloadController::class, 'part'])
    ->whereUuid('download')->whereNumber('part')->name('reports.download.part')->middleware('auth');

Route::get('/documents/{document}/view', [DocumentController::class, 'view'])
    ->name('documents.view')
    ->middleware('auth');
Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])
    ->name('documents.destroy')
    ->middleware('auth');

// ── Candidate public upload & live tracker (token-gated, no auth) ────────────
Route::get('/upload/{token}', [UploadController::class, 'show'])->name('candidate.upload.show');
Route::post('/upload/{token}', [UploadController::class, 'store'])->name('candidate.upload.store')->middleware('throttle:candidate-upload');
Route::get('/track/{token}', [TrackingController::class, 'show'])->name('cases.track');
