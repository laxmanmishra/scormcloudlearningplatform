<?php

use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| SCORM Platform API Routes
|--------------------------------------------------------------------------
|
| All routes are prefixed with /api (set in bootstrap/app.php).
| Rate limiting is handled by the 'scorm-api' throttle defined
| in App\Providers\AppServiceProvider.
|
*/

// ── Course Launch ────────────────────────────────────────────────────────────
Route::prefix('course')->middleware(['throttle:scorm-api'])->group(function () {

    // Start an anonymous SCORM course session
    // POST /api/course/start
    Route::post('start', [CourseController::class, 'start']);

    // Look up an existing session by guest_id (for cross-device resume)
    // POST /api/course/lookup
    Route::post('lookup', [CourseController::class, 'lookup']);

    // Resume an existing session with a fresh launch link
    // POST /api/course/resume
    Route::post('resume', [CourseController::class, 'resume']);

    // Sync progress for a registration from SCORM Cloud
    // GET /api/course/progress/{registrationId}?session_token=
    Route::get('progress/{registrationId}', [CourseController::class, 'progress']);

    // Wrapper posts chapter completion data
    // POST /api/course/chapter-progress
    Route::post('chapter-progress', [CourseController::class, 'chapterProgress']);
});

// ── Reporting ─────────────────────────────────────────────────────────────────
Route::prefix('reports')->group(function () {

    // Aggregate summary statistics
    // GET /api/reports/summary?course_id=
    Route::get('summary', [ReportController::class, 'summary']);

    // Paginated list of local registration records
    // GET /api/reports/registrations
    Route::get('registrations', [ReportController::class, 'registrations']);

    // Stream a CSV export (live from SCORM Cloud)
    // GET /api/reports/export/csv?course_id=
    Route::get('export/csv', [ReportController::class, 'exportCsv']);

    // On-demand Google Sheets push
    // POST /api/reports/push/google-sheets
    Route::post('push/google-sheets', [ReportController::class, 'pushGoogleSheets']);

    // Report job history
    // GET /api/reports/logs
    Route::get('logs', [ReportController::class, 'logs']);
});

// ── SCORM Cloud Webhook ───────────────────────────────────────────────────────
// Exempt from CSRF — SCORM Cloud POSTs from external server
// POST /api/webhook/scorm
Route::post('webhook/scorm', [WebhookController::class, 'handle'])
     ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class]);
