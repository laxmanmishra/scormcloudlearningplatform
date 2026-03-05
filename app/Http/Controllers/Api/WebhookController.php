<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CourseRegistration;
use App\Services\ScormCloudService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Handles SCORM Cloud postback webhooks.
 *
 * Configure your SCORM Cloud app to POST to:
 *   POST /api/webhook/scorm
 *
 * Enable webhook auth in SCORM Cloud and set REPORT_WEBHOOK_SECRET in .env.
 */
class WebhookController extends Controller
{
    public function __construct(private readonly ScormCloudService $scorm) {}

    public function handle(Request $request): JsonResponse
    {
        // --- Signature validation ---
        $secret    = config('scorm.reporting.webhook.secret');
        $signature = $request->header('X-SCORM-Signature');

        if ($secret && $signature) {
            $expected = hash_hmac('sha256', $request->getContent(), $secret);
            if (!hash_equals($expected, $signature)) {
                Log::warning('SCORM webhook: invalid signature');
                return response()->json(['error' => 'Invalid signature'], 401);
            }
        }

        $payload = $request->json()->all();
        $event   = $payload['event']          ?? 'unknown';
        $regId   = $payload['registrationId'] ?? null;

        Log::info('SCORM webhook received', ['event' => $event, 'registrationId' => $regId]);

        if ($regId) {
            // Bust cache so next progress call gets fresh data
            $this->scorm->bustProgressCache($regId);

            // Sync progress to local DB eagerly
            $registration = CourseRegistration::where('registration_id', $regId)->first();
            if ($registration) {
                try {
                    $progress   = $this->scorm->getRegistrationProgress($regId);
                    $completion = strtolower($progress['registrationCompletion'] ?? 'unknown');
                    $success    = strtolower($progress['registrationSuccess']   ?? 'unknown');
                    $score      = $progress['score']['scaled'] ?? null;
                    $totalSecs  = $progress['totalSecondsTracked'] ?? 0;

                    $status = match (true) {
                        $completion === 'completed' && $success === 'passed' => 'passed',
                        $completion === 'completed' && $success === 'failed' => 'failed',
                        $completion === 'completed'                          => 'completed',
                        $completion === 'incomplete'                         => 'incomplete',
                        default                                              => 'unknown',
                    };

                    $registration->update([
                        'completion_status'     => $status,
                        'score'                 => $score !== null ? round($score * 100) : null,
                        'total_seconds_tracked' => $totalSecs,
                        'completed_at'          => in_array($status, ['completed', 'passed']) ? now() : null,
                        'last_synced_at'        => now(),
                    ]);
                } catch (\Throwable $e) {
                    Log::error('Webhook progress sync failed', ['error' => $e->getMessage()]);
                }
            }
        }

        return response()->json(['received' => true]);
    }
}
