<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CourseRegistration;
use App\Models\ReportLog;
use App\Services\ReportExportService;
use App\Services\ScormCloudService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReportController extends Controller
{
    public function __construct(
        private readonly ScormCloudService $scorm,
        private readonly ReportExportService $exporter,
    ) {}

    // -------------------------------------------------------------------------
    // GET /api/reports/summary
    // -------------------------------------------------------------------------

    /**
     * Returns aggregate completion metrics stored locally.
     */
    public function summary(Request $request): JsonResponse
    {
        $courseId = $request->query('course_id');

        $query = CourseRegistration::query();
        if ($courseId) {
            $query->where('course_id', $courseId);
        }

        $total     = $query->count();
        $completed = (clone $query)->whereIn('completion_status', ['completed', 'passed'])->count();
        $failed    = (clone $query)->where('completion_status', 'failed')->count();
        $inProg    = (clone $query)->where('completion_status', 'incomplete')->count();
        $avgScore  = (clone $query)->whereNotNull('score')->avg('score');
        $avgMins   = (clone $query)->avg('total_seconds_tracked');

        return response()->json([
            'total_registrations' => $total,
            'completed'           => $completed,
            'failed'              => $failed,
            'in_progress'         => $inProg,
            'completion_rate'     => $total > 0 ? round(($completed / $total) * 100, 1) : 0,
            'average_score'       => $avgScore ? round($avgScore, 1) : null,
            'average_minutes'     => $avgMins  ? round($avgMins / 60, 1) : null,
        ]);
    }

    // -------------------------------------------------------------------------
    // GET /api/reports/registrations
    // -------------------------------------------------------------------------

    /**
     * Paginated list of local registration records with learner info.
     */
    public function registrations(Request $request): JsonResponse
    {
        $request->validate([
            'course_id'         => ['nullable', 'string'],
            'completion_status' => ['nullable', 'string'],
            'per_page'          => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $query = CourseRegistration::with('learner')
            ->orderBy('created_at', 'desc');

        if ($request->filled('course_id')) {
            $query->where('course_id', $request->course_id);
        }
        if ($request->filled('completion_status')) {
            $query->where('completion_status', $request->completion_status);
        }

        $paged = $query->paginate($request->integer('per_page', 50));

        return response()->json($paged);
    }

    // -------------------------------------------------------------------------
    // GET /api/reports/export/csv
    // -------------------------------------------------------------------------

    /**
     * Stream a CSV export of all registrations pulled live from SCORM Cloud.
     */
    public function exportCsv(Request $request): Response
    {
        $courseId = $request->query('course_id');

        try {
            $rows = $this->scorm->buildProgressReport($courseId);
        } catch (Throwable $e) {
            Log::error('CSV export failed', ['error' => $e->getMessage()]);
            abort(500, 'Failed to fetch data from SCORM Cloud.');
        }

        $filename = 'scorm-report-' . now()->format('Y-m-d-His') . '.csv';
        $headers  = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $output = fopen('php://output', 'w');
        ob_start();

        if (!empty($rows)) {
            fputcsv($output, array_keys($rows[0]));
            foreach ($rows as $row) {
                fputcsv($output, $row);
            }
        }
        fclose($output);
        $csv = ob_get_clean();

        return response($csv, 200, $headers);
    }

    // -------------------------------------------------------------------------
    // POST /api/reports/push/google-sheets
    // -------------------------------------------------------------------------

    /**
     * Trigger an on-demand Google Sheets push.
     */
    public function pushGoogleSheets(Request $request): JsonResponse
    {
        if (!config('scorm.reporting.google_sheets.enabled')) {
            return response()->json(['error' => 'Google Sheets reporting is not enabled.'], 422);
        }

        $log = ReportLog::create([
            'type'       => 'google_sheets',
            'status'     => 'pending',
            'started_at' => now(),
        ]);

        try {
            $rows = $this->scorm->buildProgressReport($request->query('course_id'));
            $this->exporter->pushToGoogleSheets($rows, $log);

            return response()->json([
                'success'          => true,
                'records_exported' => count($rows),
                'log_id'           => $log->id,
            ]);
        } catch (Throwable $e) {
            $log->update(['status' => 'failed', 'error_message' => $e->getMessage(), 'finished_at' => now()]);
            Log::error('Google Sheets push failed', ['error' => $e->getMessage()]);
            return response()->json(['error' => 'Google Sheets push failed: ' . $e->getMessage()], 500);
        }
    }

    // -------------------------------------------------------------------------
    // GET /api/reports/logs
    // -------------------------------------------------------------------------

    public function logs(): JsonResponse
    {
        $logs = ReportLog::orderBy('created_at', 'desc')->paginate(30);
        return response()->json($logs);
    }
}
