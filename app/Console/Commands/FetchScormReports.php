<?php

namespace App\Console\Commands;

use App\Models\ReportLog;
use App\Services\ReportExportService;
use App\Services\ScormCloudService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hourly scheduled command that:
 *  1. Fetches all registration progress from SCORM Cloud
 *  2. Saves a local CSV
 *  3. Optionally pushes to Google Sheets / Email / Webhook
 *
 * Schedule: defined in bootstrap/app.php  (or routes/console.php for older Laravel)
 *
 * Manual run:
 *   php artisan scorm:fetch-reports
 *   php artisan scorm:fetch-reports --course=course-123 --export=sheets,email
 */
class FetchScormReports extends Command
{
    protected $signature = 'scorm:fetch-reports
        {--course= : Limit to a specific SCORM Cloud course ID}
        {--export= : Comma-separated destinations: csv,sheets,email,webhook (default: csv)}
        {--limit=0 : Max registrations to fetch (0 = all)}';

    protected $description = 'Fetch SCORM Cloud registration progress and export to configured destinations';

    public function __construct(
        private readonly ScormCloudService $scorm,
        private readonly ReportExportService $exporter,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $courseId   = $this->option('course') ?: null;
        $limit      = (int) $this->option('limit');
        $exportList = array_filter(explode(',', $this->option('export') ?: 'csv'));

        $this->info('Fetching SCORM Cloud progress data...');

        $log = ReportLog::create([
            'type'       => 'csv',
            'status'     => 'running',
            'started_at' => now(),
        ]);

        try {
            $rows  = $this->scorm->buildProgressReport($courseId, $limit);
            $count = count($rows);
            $this->info("Fetched {$count} registration(s).");

            // Always save a local CSV for audit purposes
            if (in_array('csv', $exportList) || empty($exportList)) {
                $path = $this->exporter->saveCsv($rows, $log);
                $this->info("CSV saved: {$path}");
            }

            // Google Sheets
            if (in_array('sheets', $exportList) && config('scorm.reporting.google_sheets.enabled')) {
                $this->info('Pushing to Google Sheets...');
                $sheetsLog = ReportLog::create(['type' => 'google_sheets', 'status' => 'running', 'started_at' => now()]);
                $this->exporter->pushToGoogleSheets($rows, $sheetsLog);
                $this->info('Google Sheets updated.');
            }

            // Email
            if (in_array('email', $exportList) && config('scorm.reporting.email.enabled')) {
                $this->info('Sending email report...');
                $emailLog = ReportLog::create(['type' => 'email', 'status' => 'running', 'started_at' => now()]);
                $this->exporter->sendEmailReport($rows, $emailLog);
                $this->info('Email sent.');
            }

            // Webhook
            if (in_array('webhook', $exportList) && config('scorm.reporting.webhook.enabled')) {
                $this->info('Sending webhook...');
                $whLog = ReportLog::create(['type' => 'webhook', 'status' => 'running', 'started_at' => now()]);
                $this->exporter->pushWebhook($rows, $whLog);
                $this->info('Webhook delivered.');
            }

            $log->update([
                'status'           => 'success',
                'records_exported' => $count,
                'finished_at'      => now(),
            ]);

            $this->info("Done. {$count} records exported.");
            return self::SUCCESS;
        } catch (Throwable $e) {
            $log->update(['status' => 'failed', 'error_message' => $e->getMessage(), 'finished_at' => now()]);
            $this->error('Report fetch failed: ' . $e->getMessage());
            Log::error('scorm:fetch-reports failed', ['error' => $e->getMessage()]);
            return self::FAILURE;
        }
    }
}
