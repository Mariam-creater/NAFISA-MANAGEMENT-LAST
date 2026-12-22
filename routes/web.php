<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\BackupController;

// Auth Routes (public, brute-force rate limited)
Route::get('/login', [AuthController::class, 'showLogin'])->name('login')->middleware('guest');
Route::post('/login', [AuthController::class, 'login'])->name('login.submit')->middleware('throttle:5,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Secure HTTP Cron Endpoint for Render Free Plan (external cron services like cron-job.org)
Route::get('/cron/rent-reminders', function (\Illuminate\Http\Request $request, \App\Services\NotificationService $notificationService) {
    $expectedToken = config('hostel.cron_secret');
    $providedToken = $request->query('token') ?: $request->header('X-Cron-Token');

    if (empty($expectedToken) || empty($providedToken) || !hash_equals((string) $expectedToken, (string) $providedToken)) {
        return response()->json(['error' => 'Unauthorized cron token.'], 403);
    }

    $summary = $notificationService->sendThreeDayRentReminders();

    return response()->json([
        'status' => 'ok',
        'summary' => $summary,
    ]);
})->name('cron.rent-reminders')->middleware('throttle:10,1');

// Secure HTTP Cron Endpoint for Daily Automated Gmail Backup (Render Free Plan friendly)
Route::get('/cron/daily-backup', function (\Illuminate\Http\Request $request, \App\Services\BackupService $backupService) {
    $expectedToken = config('hostel.cron_secret');
    $providedToken = $request->query('token') ?: $request->header('X-Cron-Token');

    if (empty($expectedToken) || empty($providedToken) || !hash_equals((string) $expectedToken, (string) $providedToken)) {
        return response()->json(['error' => 'Unauthorized cron token.'], 403);
    }

    $result = $backupService->runDailyBackupIfDue();

    return response()->json([
        'status' => 'ok',
        'result' => $result,
    ]);
})->name('cron.daily-backup')->middleware('throttle:5,1');

// Public Signed PDF Receipt Download (accessible by tenant via WhatsApp link without login)
Route::get('/receipts/public/{payment}/pdf', [PaymentController::class, 'publicDownloadReceipt'])
    ->name('receipts.pdf.public')
    ->middleware(['signed', 'throttle:30,1']);

// Protected Routes (require auth)
Route::middleware('auth')->group(function () {

    // Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Tenants Lifecycle & Records
    Route::prefix('tenants')->name('tenants.')->group(function () {
        Route::get('/', [TenantController::class, 'index'])->name('index');
        Route::post('/', [TenantController::class, 'store'])->name('store');
        Route::put('/{tenant}', [TenantController::class, 'update'])->name('update');
        Route::delete('/{tenant}', [TenantController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/restore', [TenantController::class, 'restore'])->name('restore');
        Route::delete('/{id}/force', [TenantController::class, 'forceDelete'])->name('forceDelete');
        Route::post('/{tenant}/remind', [TenantController::class, 'sendReminder'])->name('remind')->middleware('throttle:20,1');
        Route::get('/{id}/dossier', [TenantController::class, 'dossier'])->name('dossier');
    });

    // Dynamic Room Inventory & Registry (CRUD + Bulk)
    Route::prefix('rooms')->name('rooms.')->group(function () {
        Route::get('/', [RoomController::class, 'index'])->name('index');
        Route::post('/', [RoomController::class, 'store'])->name('store');
        Route::post('/bulk', [RoomController::class, 'bulkStore'])->name('bulk');
        Route::put('/{room}', [RoomController::class, 'update'])->name('update');
        Route::delete('/{room}', [RoomController::class, 'destroy'])->name('destroy');
    });

    // Billing & Receipts
    Route::prefix('payments')->name('payments.')->group(function () {
        Route::get('/', [PaymentController::class, 'index'])->name('index');
        Route::post('/', [PaymentController::class, 'store'])->name('store');
        Route::get('/{payment}/receipt', [PaymentController::class, 'downloadReceipt'])->name('receipt');
        Route::post('/{payment}/resend', [PaymentController::class, 'resend'])->name('resend')->middleware('throttle:20,1');
        Route::post('/{payment}/resend/{channel}', [PaymentController::class, 'resendChannel'])->name('resend.channel')->middleware('throttle:20,1');
    });

    // Financial Reports & One-Click Exports
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/export/excel', [ReportController::class, 'exportExcel'])->name('export.excel');
        Route::get('/export/pdf', [ReportController::class, 'exportPdf'])->name('export.pdf');
    });

    // Manual Cloud Backup Trigger (Direct route & Settings route)
    Route::post('/backup/trigger', [BackupController::class, 'triggerManualBackup'])->name('backup.trigger')->middleware('throttle:6,1');

    // Settings & Local Runtime Backup / Restore
    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [BackupController::class, 'index'])->name('index');
        Route::post('/backup/trigger', [BackupController::class, 'triggerManualBackup'])->name('backup.trigger.alias')->middleware('throttle:6,1');
        Route::post('/backup/restore', [BackupController::class, 'restore'])->name('backup.restore')->middleware('throttle:4,1');
    });

    Route::get('/backups/download/{filename}', [BackupController::class, 'download'])->name('backups.download');
});
