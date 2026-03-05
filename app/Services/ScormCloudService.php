<?php

namespace App\Services;

use App\Models\CourseRegistration;
use App\Models\GuestLearner;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * SCORM Cloud REST API v2 integration service.
 *
 * Docs: https://cloud.scorm.com/docs/v2/reference/swagger/
 * Authentication: HTTP Basic — appId:secretKey per request.
 */
class ScormCloudService
{
    private Client $http;
    private string $baseUrl;
    private string $appId;
    private string $secretKey;

    public function __construct()
    {
        $this->appId     = config('scorm.app_id');
        $this->secretKey = config('scorm.secret_key');
        $this->baseUrl   = rtrim(config('scorm.base_url'), '/');

        $this->http = new Client([
            'base_uri' => $this->baseUrl . '/',
            'timeout'  => 30,
            'auth'     => [$this->appId, $this->secretKey],
            'headers'  => [
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // Courses
    // -------------------------------------------------------------------------

    /**
     * List all courses in the SCORM Cloud application.
     */
    public function listCourses(): array
    {
        return $this->get('courses');
    }

    /**
     * Retrieve metadata for a single course.
     */
    public function getCourse(string $courseId): array
    {
        return $this->get("courses/{$courseId}");
    }

    // -------------------------------------------------------------------------
    // Registrations
    // -------------------------------------------------------------------------

    /**
     * Create a new registration for an anonymous (guest) learner.
     *
     * @param  string  $courseId         SCORM Cloud course ID
     * @param  string  $registrationId   Unique registration UUID
     * @param  string  $learnerId        Guest learner UUID (guest-{uuid})
     * @param  string  $firstName
     * @param  string  $lastName
     * @param  string|null $email
     * @return array   Raw API response body
     */
    public function createRegistration(
        string $courseId,
        string $registrationId,
        string $learnerId,
        string $firstName = 'Guest',
        string $lastName = 'User',
        ?string $email = null
    ): array {
        $payload = [
            'courseId'       => $courseId,
            'registrationId' => $registrationId,
            'learner'        => array_filter([
                'id'        => $learnerId,
                'firstName' => $firstName,
                'lastName'  => $lastName,
                'email'     => $email,
            ]),
        ];

        $response = $this->post('registrations', $payload);

        Log::info('ScormCloud: registration created', [
            'registrationId' => $registrationId,
            'courseId'       => $courseId,
            'learnerId'      => $learnerId,
        ]);

        // Apply player UI settings immediately after registration creation.
        $this->setRegistrationConfiguration($registrationId, [
            'PlayerShowCourseStructure' => 'false',
            'PlayerShowNavBar'          => 'false',
            'PlayerShowTitleBar'        => 'false',
        ]);

        return $response;
    }

    /**
     * Set configuration settings on an existing registration.
     *
     * @param  string  $registrationId
     * @param  array<string, string>  $settings  Map of settingId => value
     */
    public function setRegistrationConfiguration(string $registrationId, array $settings): void
    {
        $payload = [
            'settings' => array_map(
                fn (string $id, string $value) => ['settingId' => $id, 'value' => $value],
                array_keys($settings),
                array_values($settings)
            ),
        ];

        $this->post("registrations/{$registrationId}/configuration", $payload);

        Log::info('ScormCloud: registration configuration set', [
            'registrationId' => $registrationId,
            'settings'       => $settings,
        ]);
    }

    /**
     * Build a launch URL for an existing registration.
     *
     * @param  string  $registrationId
     * @param  string  $redirectOnExit  URL to redirect the learner to after course close
     * @return string  Launch URL
     */
    public function getLaunchUrl(string $registrationId, ?string $redirectOnExit = null): string
    {
        $cacheKey = "scorm_launch_{$registrationId}";
        $ttl      = config('scorm.launch_link_ttl', 120);

        return Cache::remember($cacheKey, $ttl * 60, function () use ($registrationId, $redirectOnExit) {
            $url  = "registrations/{$registrationId}/launchLink";
            $body = [
                'expiry' => config('scorm.launch_link_ttl', 120) * 60,
            ];

            if ($redirectOnExit) {
                $body['redirectOnExitUrl'] = $redirectOnExit;
            }

            $result = $this->post($url, $body);

            return $result['launchLink'] ?? throw new RuntimeException('No launchLink in SCORM Cloud response');
        });
    }

    /**
     * Get the full progress report for a single registration.
     */
    public function getRegistrationProgress(string $registrationId): array
    {
        $cacheKey = "scorm_progress_{$registrationId}";
        $ttl      = config('scorm.registration_cache_ttl', 3600);

        return Cache::remember($cacheKey, $ttl, function () use ($registrationId) {
            // SCORM Cloud v2: progress data lives on the registration resource itself.
            // GET /registrations/{id}/progress does not exist — correct path is GET /registrations/{id}
            return $this->get("registrations/{$registrationId}", ['includeChildResults' => 'true']);
        });
    }

    /**
     * Bust the progress cache for a registration (call after webhooks).
     */
    public function bustProgressCache(string $registrationId): void
    {
        Cache::forget("scorm_progress_{$registrationId}");
        Cache::forget("scorm_launch_{$registrationId}");
    }

    /**
     * List all registrations, optionally filtered by courseId.
     */
    public function listRegistrations(?string $courseId = null, int $more = 0): array
    {
        $query = [];
        if ($courseId) {
            $query['courseId'] = $courseId;
        }
        if ($more) {
            $query['more'] = $more;
        }

        return $this->get('registrations', $query);
    }

    /**
     * Delete a registration from SCORM Cloud (GDPR / cleanup).
     */
    public function deleteRegistration(string $registrationId): void
    {
        $this->delete("registrations/{$registrationId}");
        $this->bustProgressCache($registrationId);
    }

    // -------------------------------------------------------------------------
    // Reporting helpers
    // -------------------------------------------------------------------------

    /**
     * Fetch progress for all registrations and return a normalized flat array
     * suitable for CSV / Google Sheets export.
     *
     * @param  string|null  $courseId   Limit to one course
     * @param  int          $limit      Maximum registrations to fetch (0 = all)
     * @return array<int, array>
     */
    public function buildProgressReport(?string $courseId = null, int $limit = 0): array
    {
        $rows          = [];
        $moreToken     = null;
        $fetched       = 0;

        do {
            $params = [];
            if ($courseId) {
                $params['courseId'] = $courseId;
            }
            if ($moreToken) {
                $params['more'] = $moreToken;
            }

            $response   = $this->get('registrations', $params);
            $registrations = $response['registrations'] ?? [];
            $moreToken  = $response['more'] ?? null;

            foreach ($registrations as $reg) {
                $progress  = $reg['registrationCompletion'] ?? 'UNKNOWN';
                $success   = $reg['registrationSuccess']   ?? 'UNKNOWN';
                $score     = $reg['score']['scaled']       ?? null;
                $totalTime = $reg['totalSecondsTracked']   ?? 0;

                $rows[] = [
                    'registration_id'   => $reg['id'],
                    'course_id'         => $reg['course']['id']    ?? '',
                    'course_title'      => $reg['course']['title'] ?? '',
                    'learner_id'        => $reg['learner']['id']   ?? '',
                    'learner_name'      => trim(($reg['learner']['firstName'] ?? '') . ' ' . ($reg['learner']['lastName'] ?? '')),
                    'completion_status' => strtolower($progress),
                    'success_status'    => strtolower($success),
                    'score'             => $score !== null ? round($score * 100) : null,
                    'total_minutes'     => round($totalTime / 60, 2),
                    'created_date'      => $reg['createdDate'] ?? '',
                    'updated_date'      => $reg['updatedDate'] ?? '',
                ];

                $fetched++;
                if ($limit > 0 && $fetched >= $limit) {
                    break 2;
                }
            }
        } while ($moreToken);

        return $rows;
    }

    // -------------------------------------------------------------------------
    // HTTP helpers
    // -------------------------------------------------------------------------

    private function get(string $endpoint, array $query = []): array
    {
        try {
            $options = $query ? ['query' => $query] : [];
            $response = $this->http->get($endpoint, $options);
            return json_decode((string) $response->getBody(), true) ?? [];
        } catch (ClientException $e) {
            $this->handleClientException($e, 'GET', $endpoint);
        } catch (GuzzleException $e) {
            throw new RuntimeException("SCORM Cloud API error [{$endpoint}]: " . $e->getMessage(), 0, $e);
        }
    }

    private function post(string $endpoint, array $payload = []): array
    {
        try {
            $response = $this->http->post($endpoint, ['json' => $payload]);
            $body = (string) $response->getBody();
            return $body ? (json_decode($body, true) ?? []) : [];
        } catch (ClientException $e) {
            $this->handleClientException($e, 'POST', $endpoint);
        } catch (GuzzleException $e) {
            throw new RuntimeException("SCORM Cloud API error [{$endpoint}]: " . $e->getMessage(), 0, $e);
        }
    }

    private function delete(string $endpoint): void
    {
        try {
            $this->http->delete($endpoint);
        } catch (ClientException $e) {
            $this->handleClientException($e, 'DELETE', $endpoint);
        } catch (GuzzleException $e) {
            throw new RuntimeException("SCORM Cloud API error [{$endpoint}]: " . $e->getMessage(), 0, $e);
        }
    }

    private function handleClientException(ClientException $e, string $method, string $endpoint): never
    {
        $statusCode = $e->getResponse()->getStatusCode();
        $body       = (string) $e->getResponse()->getBody();
        $decoded    = json_decode($body, true);
        $message    = $decoded['message'] ?? $body;

        Log::error("ScormCloud API {$method} {$endpoint} failed", [
            'status'  => $statusCode,
            'message' => $message,
        ]);

        throw new RuntimeException("SCORM Cloud [{$statusCode}]: {$message}");
    }
}
