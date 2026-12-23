<?php

use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\ApbdEvaluationController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BudgetEntryController;
use App\Http\Controllers\Api\BudgetImportController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\IndikatorController;
use App\Http\Controllers\Api\KegiatanController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OpdController;
use App\Http\Controllers\Api\PrioritasKabupatenController;
use App\Http\Controllers\Api\PrioritasNasionalController;
use App\Http\Controllers\Api\PrioritasProvinsiController;
use App\Http\Controllers\Api\ProgramController;
use App\Http\Controllers\Api\RecapController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\SubkegiatanController;
use App\Http\Controllers\Api\SubmissionPeriodController;
use App\Http\Controllers\Api\TahunAnggaranController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public routes
    Route::get('/settings/public', [SettingController::class, 'identity'])->middleware('throttle:60,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

    // Protected routes
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::put('/me/profile', [AuthController::class, 'updateProfile'])->middleware('throttle:6,1');
        Route::put('/me/password', [AuthController::class, 'updatePassword'])->middleware('throttle:6,1');

        // Application settings & dashboard summary — all authenticated roles
        Route::middleware('role:ADMIN,OPERATOR,VERIFIKATOR,PIMPINAN')->group(function () {
            Route::get('/settings', [SettingController::class, 'index']);
            Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
        });

        // Rekapitulasi & laporan — roles holding rekap.view / report.view (all four roles)
        Route::middleware('role:ADMIN,OPERATOR,VERIFIKATOR,PIMPINAN')->group(function () {
            Route::get('/reports/rekap', [ReportController::class, 'rekap']);
            Route::get('/recap/opd', [RecapController::class, 'opd']);
            Route::get('/recap/hierarki', [RecapController::class, 'hierarchy']);
            Route::get('/reports/preview', [RecapController::class, 'preview']);
            Route::get('/reports/export', [RecapController::class, 'export'])->middleware('throttle:30,1');
        });

        // Evaluasi APBD — lintas SKPD, diisi Admin
        Route::get('/evaluation', [ApbdEvaluationController::class, 'show'])->middleware('role:ADMIN,PIMPINAN');
        Route::put('/evaluation', [ApbdEvaluationController::class, 'update'])->middleware('role:ADMIN');

        // Settings writes & role matrix — ADMIN only
        Route::middleware('role:ADMIN')->group(function () {
            Route::put('/settings', [SettingController::class, 'update']);
            Route::get('/roles', [RoleController::class, 'index']);
        });

        // Master data reads — visible to all authenticated roles (needed for form dropdowns)
        Route::middleware('role:ADMIN,OPERATOR,VERIFIKATOR,PIMPINAN')->group(function () {
            Route::get('/master/opds', [OpdController::class, 'index']);
            Route::get('/master/opds/{id}', [OpdController::class, 'show']);
            Route::get('/master/tahun-anggaran', [TahunAnggaranController::class, 'index']);
            Route::get('/master/tahun-anggaran/{id}', [TahunAnggaranController::class, 'show']);
            Route::get('/master/prioritas-nasional', [PrioritasNasionalController::class, 'index']);
            Route::get('/master/prioritas-nasional/{id}', [PrioritasNasionalController::class, 'show']);
            Route::get('/master/prioritas-provinsi', [PrioritasProvinsiController::class, 'index']);
            Route::get('/master/prioritas-provinsi/{id}', [PrioritasProvinsiController::class, 'show']);
            Route::get('/master/prioritas-kabupaten', [PrioritasKabupatenController::class, 'index']);
            Route::get('/master/prioritas-kabupaten/{id}', [PrioritasKabupatenController::class, 'show']);
            Route::get('/master/programs', [ProgramController::class, 'index']);
            Route::get('/master/programs/{id}', [ProgramController::class, 'show']);
            Route::get('/master/kegiatans', [KegiatanController::class, 'index']);
            Route::get('/master/kegiatans/{id}', [KegiatanController::class, 'show']);
            Route::get('/master/subkegiatans', [SubkegiatanController::class, 'index']);
            Route::get('/master/subkegiatans/{id}', [SubkegiatanController::class, 'show']);
            Route::get('/master/indikators', [IndikatorController::class, 'index']);
            Route::get('/master/indikators/{id}', [IndikatorController::class, 'show']);
            Route::get('/master/submission-periods', [SubmissionPeriodController::class, 'index']);
            Route::get('/master/submission-periods/{id}', [SubmissionPeriodController::class, 'show']);
        });

        // Master data writes — ADMIN only
        Route::middleware('role:ADMIN')->group(function () {
            Route::post('/master/opds', [OpdController::class, 'store']);
            Route::put('/master/opds/{id}', [OpdController::class, 'update']);
            Route::delete('/master/opds/{id}', [OpdController::class, 'destroy']);
            Route::post('/master/tahun-anggaran', [TahunAnggaranController::class, 'store']);
            Route::put('/master/tahun-anggaran/{id}', [TahunAnggaranController::class, 'update']);
            Route::delete('/master/tahun-anggaran/{id}', [TahunAnggaranController::class, 'destroy']);
            Route::post('/master/prioritas-nasional', [PrioritasNasionalController::class, 'store']);
            Route::put('/master/prioritas-nasional/{id}', [PrioritasNasionalController::class, 'update']);
            Route::delete('/master/prioritas-nasional/{id}', [PrioritasNasionalController::class, 'destroy']);
            Route::post('/master/prioritas-provinsi', [PrioritasProvinsiController::class, 'store']);
            Route::put('/master/prioritas-provinsi/{id}', [PrioritasProvinsiController::class, 'update']);
            Route::delete('/master/prioritas-provinsi/{id}', [PrioritasProvinsiController::class, 'destroy']);
            Route::post('/master/prioritas-kabupaten', [PrioritasKabupatenController::class, 'store']);
            Route::put('/master/prioritas-kabupaten/{id}', [PrioritasKabupatenController::class, 'update']);
            Route::delete('/master/prioritas-kabupaten/{id}', [PrioritasKabupatenController::class, 'destroy']);
            Route::post('/master/programs', [ProgramController::class, 'store']);
            Route::put('/master/programs/{id}', [ProgramController::class, 'update']);
            Route::delete('/master/programs/{id}', [ProgramController::class, 'destroy']);
            Route::post('/master/kegiatans', [KegiatanController::class, 'store']);
            Route::put('/master/kegiatans/{id}', [KegiatanController::class, 'update']);
            Route::delete('/master/kegiatans/{id}', [KegiatanController::class, 'destroy']);
            Route::post('/master/subkegiatans', [SubkegiatanController::class, 'store']);
            Route::put('/master/subkegiatans/{id}', [SubkegiatanController::class, 'update']);
            Route::delete('/master/subkegiatans/{id}', [SubkegiatanController::class, 'destroy']);
            Route::post('/master/indikators', [IndikatorController::class, 'store']);
            Route::put('/master/indikators/{id}', [IndikatorController::class, 'update']);
            Route::delete('/master/indikators/{id}', [IndikatorController::class, 'destroy']);
            Route::post('/master/submission-periods', [SubmissionPeriodController::class, 'store']);
            Route::put('/master/submission-periods/{id}', [SubmissionPeriodController::class, 'update']);
            Route::delete('/master/submission-periods/{id}', [SubmissionPeriodController::class, 'destroy']);
        });

        // User management — ADMIN only
        Route::middleware('role:ADMIN')->group(function () {
            Route::apiResource('/users', UserController::class)->except(['create', 'edit']);
        });

        // Activity log — ADMIN and PIMPINAN (read-only)
        Route::middleware('role:ADMIN,PIMPINAN')->group(function () {
            Route::get('/activity-logs', [ActivityLogController::class, 'index']);
            Route::get('/activity-logs/{id}', [ActivityLogController::class, 'show']);
        });

        // Notifications — all authenticated roles (own notifications)
        Route::middleware('role:ADMIN,OPERATOR,VERIFIKATOR,PIMPINAN')->group(function () {
            Route::get('/notifications', [NotificationController::class, 'index']);
            Route::get('/notifications/{id}', [NotificationController::class, 'show']);
            Route::post('/notifications/{id}/mark-read', [NotificationController::class, 'markRead']);
            Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead']);
        });

        // Budget entry reads — all roles (SKPD narrowing enforced inside controller)
        Route::middleware('role:ADMIN,OPERATOR,VERIFIKATOR,PIMPINAN')->group(function () {
            Route::get('/budget-entries', [BudgetEntryController::class, 'index']);
            Route::get('/budget-entries/{id}', [BudgetEntryController::class, 'show']);
            Route::get('/budget-entries/{id}/submission-check', [BudgetEntryController::class, 'submissionCheck']);
            Route::get('/budget-entries/{id}/history', [BudgetEntryController::class, 'history']);
        });

        // Budget entry writes — OPERATOR only
        Route::middleware('role:OPERATOR')->group(function () {
            Route::post('/budget-entries', [BudgetEntryController::class, 'store']);
            Route::put('/budget-entries/{id}', [BudgetEntryController::class, 'update']);
            Route::delete('/budget-entries/{id}', [BudgetEntryController::class, 'destroy']);
            Route::post('/budget-entries/{id}/submit', [BudgetEntryController::class, 'submit']);
        });

        // Import history — operators see their own uploads, ADMIN sees all
        Route::middleware('role:ADMIN,OPERATOR')->group(function () {
            Route::get('/import-histories', [BudgetImportController::class, 'index']);
            Route::get('/import-histories/{id}', [BudgetImportController::class, 'show']);
            Route::get('/import-histories/{id}/error-report', [BudgetImportController::class, 'errorReport']);
        });

        // Import Excel — OPERATOR (permission budget.import): template, preview, confirm, cancel
        Route::middleware('role:OPERATOR')->prefix('imports')->group(function () {
            Route::get('/template', [BudgetImportController::class, 'template'])->middleware('throttle:30,1');
            Route::post('/preview', [BudgetImportController::class, 'preview'])->middleware('throttle:20,1');
            Route::post('/{id}/confirm', [BudgetImportController::class, 'confirm'])->middleware('throttle:10,1');
            Route::post('/{id}/cancel', [BudgetImportController::class, 'cancel'])->middleware('throttle:20,1');
        });

        // Verification — VERIFIKATOR only
        Route::middleware('role:VERIFIKATOR')->group(function () {
            Route::post('/budget-entries/{id}/start-review', [BudgetEntryController::class, 'startReview']);
            Route::get('/budget-entries/{id}/verification-check', [BudgetEntryController::class, 'verificationCheck']);
            Route::post('/budget-entries/{id}/verify', [BudgetEntryController::class, 'verify']);
            Route::get('/budget-entries/{id}/verification-histories', [BudgetEntryController::class, 'verificationHistories']);
        });
    });
});
