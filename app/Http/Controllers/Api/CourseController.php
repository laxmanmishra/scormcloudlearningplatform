<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChapterTracking;
use App\Models\CourseRegistration;
use App\Models\GuestLearner;
use App\Services\ScormCloudService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class CourseController extends Controller
{
    public function __construct(private readonly ScormCloudService $scorm) {}

    // -------------------------------------------------------------------------
    // POST /api/course/start
    // -------------------------------------------------------------------------

    /**
     * Creates a guest learner + SCORM Cloud registration and returns a launch URL.
     *
     * Request body (all optional):
     *   course_id  — override the default course; falls back to config('scorm.default_course_id')
     */
    public function start(Request $request): JsonResponse
    {
        $request->validate([
            'course_id' => ['nullable', 'string', 'max:200'],
        ]);

        $courseId = $request->input('course_id', config('scorm.default_course_id'));

        if (empty($courseId)) {
            return response()->json([
                'error' => 'No course_id provided and SCORM_DEFAULT_COURSE_ID is not configured.',
            ], 422);
        }

        try {
            $result = DB::transaction(function () use ($request, $courseId) {
                // 1 – Create guest learner record
                $guestId = 'guest-' . Str::uuid();
                $token   = Str::random(64);

                $learner = GuestLearner::create([
                    'guest_id'         => $guestId,
                    'session_token'    => $token,
                    'ip_address'       => $request->ip(),
                    'user_agent'       => $request->userAgent(),
                    'last_activity_at' => now(),
                ]);

                // 2 – Unique registration ID for SCORM Cloud
                $registrationId = 'reg-' . Str::uuid();

                // 3 – Create registration on SCORM Cloud
                $this->scorm->createRegistration(
                    courseId:       $courseId,
                    registrationId: $registrationId,
                    learnerId:      $guestId,
                    firstName:      'Guest',
                    lastName:       'User',
                );

                // 4 – Persist to local DB
                $registration = CourseRegistration::create([
                    'guest_learner_id' => $learner->id,
                    'registration_id'  => $registrationId,
                    'course_id'        => $courseId,
                    'completion_status'=> 'unknown',
                ]);

                // 5 – Get launch URL
                $launchUrl = $this->scorm->getLaunchUrl(
                    $registrationId,
                    config('scorm.redirect_on_exit_url')
                );

                $ttlMinutes = config('scorm.launch_link_ttl', 120);
                $registration->update([
                    'launch_url'            => $launchUrl,
                    'launch_url_expires_at' => now()->addMinutes($ttlMinutes),
                ]);

                return [
                    'guest_id'        => $guestId,
                    'session_token'   => $token,
                    'registration_id' => $registrationId,
                    'launch_url'      => $launchUrl,
                    'expires_in'      => $ttlMinutes * 60,
                ];
            });

            return response()->json([
                'success' => true,
                'data'    => $result,
            ], 201);
        } catch (Throwable $e) {
            Log::error('Course start failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return response()->json([
                'error' => 'Failed to start course. Please try again.',
            ], 500);
        }
    }

    // -------------------------------------------------------------------------
    // POST /api/course/lookup
    // -------------------------------------------------------------------------

    /**
     * Look up an existing session by guest_id.
     * Returns the session_token + latest registration so the learner can resume
     * from a different browser or device using only their saved UUID.
     */
    public function lookup(Request $request): JsonResponse
    {
        $request->validate([
            'guest_id' => ['required', 'string', 'max:100'],
        ]);

        $learner = GuestLearner::where('guest_id', $request->guest_id)->first();

        if (!$learner) {
            return response()->json(['error' => 'No session found for that Resume ID. Please check and try again.'], 404);
        }

        // Return the most recent active registration
        $registration = CourseRegistration::where('guest_learner_id', $learner->id)
            ->latest()
            ->first();

        if (!$registration) {
            return response()->json(['error' => 'No course registration found for this Resume ID.'], 404);
        }

        $learner->update(['last_activity_at' => now()]);

        return response()->json([
            'success'         => true,
            'session_token'   => $learner->session_token,
            'registration_id' => $registration->registration_id,
            'guest_id'        => $learner->guest_id,
            'completion_status' => $registration->completion_status,
        ]);
    }

    // -------------------------------------------------------------------------
    // POST /api/course/resume
    // -------------------------------------------------------------------------

    /**
     * Generates a fresh launch URL for an existing registration.
     * Requires the original session_token for lightweight auth.
     */
    public function resume(Request $request): JsonResponse
    {
        $request->validate([
            'session_token'   => ['required', 'string', 'size:64'],
            'registration_id' => ['required', 'string'],
        ]);

        $learner = GuestLearner::where('session_token', $request->session_token)->firstOrFail();

        $registration = CourseRegistration::where('registration_id', $request->registration_id)
            ->where('guest_learner_id', $learner->id)
            ->firstOrFail();

        // Re-use cached URL if still valid
        if ($registration->isLaunchUrlValid()) {
            return response()->json([
                'success'    => true,
                'launch_url' => $registration->launch_url,
            ]);
        }

        try {
            $this->scorm->bustProgressCache($registration->registration_id);

            $launchUrl  = $this->scorm->getLaunchUrl(
                $registration->registration_id,
                config('scorm.redirect_on_exit_url')
            );
            $ttlMinutes = config('scorm.launch_link_ttl', 120);

            $registration->update([
                'launch_url'            => $launchUrl,
                'launch_url_expires_at' => now()->addMinutes($ttlMinutes),
            ]);

            $learner->update(['last_activity_at' => now()]);

            return response()->json([
                'success'    => true,
                'launch_url' => $launchUrl,
                'expires_in' => $ttlMinutes * 60,
            ]);
        } catch (Throwable $e) {
            Log::error('Course resume failed', ['error' => $e->getMessage()]);
            return response()->json(['error' => 'Failed to generate launch URL.'], 500);
        }
    }

    // -------------------------------------------------------------------------
    // GET /api/course/progress/{registrationId}
    // -------------------------------------------------------------------------

    /**
     * Retrieve completion progress for a registration from SCORM Cloud,
     * then sync it to the local DB.
     */
    public function progress(Request $request, string $registrationId): JsonResponse
    {
        $request->validate([
            'session_token' => ['required', 'string', 'size:64'],
        ]);

        $learner = GuestLearner::where('session_token', $request->session_token)->firstOrFail();

        $registration = CourseRegistration::where('registration_id', $registrationId)
            ->where('guest_learner_id', $learner->id)
            ->firstOrFail();

        try {
            $progress = $this->scorm->getRegistrationProgress($registrationId);

            // Sync to local DB
            $completion = strtolower($progress['registrationCompletion'] ?? 'unknown');
            $success    = strtolower($progress['registrationSuccess']   ?? 'unknown');
            $score      = $progress['score']['scaled'] ?? null;
            $totalSecs  = $progress['totalSecondsTracked'] ?? 0;

            $status = match (true) {
                $completion === 'completed' && $success === 'passed'  => 'passed',
                $completion === 'completed' && $success === 'failed'  => 'failed',
                $completion === 'completed'                           => 'completed',
                $completion === 'incomplete'                          => 'incomplete',
                default                                               => 'unknown',
            };

            $registration->update([
                'completion_status'     => $status,
                'score'                 => $score !== null ? round($score * 100) : null,
                'total_seconds_tracked' => $totalSecs,
                'completed_at'          => $status === 'completed' ? now() : null,
                'last_synced_at'        => now(),
            ]);

            return response()->json([
                'success'  => true,
                'data'     => [
                    'registration_id'   => $registrationId,
                    'completion_status' => $status,
                    'score'             => $registration->score,
                    'total_minutes'     => round($totalSecs / 60, 2),
                    'raw'               => $progress,
                ],
            ]);
        } catch (Throwable $e) {
            Log::error('Progress fetch failed', ['registrationId' => $registrationId, 'error' => $e->getMessage()]);
            return response()->json(['error' => 'Failed to fetch progress.'], 500);
        }
    }

    // -------------------------------------------------------------------------
    // POST /api/course/chapter-progress
    // -------------------------------------------------------------------------

    /**
     * Called by the SCORM wrapper JavaScript when a chapter completes
     * or when time-spent data needs to be persisted.
     */
    public function chapterProgress(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'session_token'      => ['required', 'string', 'size:64'],
            'registration_id'    => ['required', 'string'],
            'chapter_index'      => ['required', 'integer', 'min:0'],
            'chapter_identifier' => ['required', 'string', 'max:200'],
            'lesson_status'      => ['required', 'string'],
            'seconds_spent'      => ['required', 'integer', 'min:0'],
            'scorm_location'     => ['nullable', 'string', 'max:500'],
            'completed'          => ['boolean'],
        ]);

        $learner = GuestLearner::where('session_token', $validated['session_token'])->firstOrFail();

        $registration = CourseRegistration::where('registration_id', $validated['registration_id'])
            ->where('guest_learner_id', $learner->id)
            ->firstOrFail();

        $existing = ChapterTracking::where([
            'registration_id' => $registration->id,
            'chapter_index'   => $validated['chapter_index'],
        ])->first();

        $data = [
            'chapter_identifier' => $validated['chapter_identifier'],
            'lesson_status'      => $validated['lesson_status'],
            'seconds_spent'      => $validated['seconds_spent'],
            'scorm_location'     => $validated['scorm_location'] ?? null,
            'started_at'         => $existing?->started_at ?? now(),
            'completed_at'       => ($validated['completed'] ?? false) ? now() : null,
        ];

        ChapterTracking::updateOrCreate(
            [
                'registration_id' => $registration->id,
                'chapter_index'   => $validated['chapter_index'],
            ],
            $data
        );

        $learner->update(['last_activity_at' => now()]);

        return response()->json(['success' => true]);
    }
}
