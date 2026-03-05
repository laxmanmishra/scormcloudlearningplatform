<?php

namespace App\Console\Commands;

use App\Models\CourseRegistration;
use App\Services\ScormCloudService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Delete registrations from both SCORM Cloud and the local DB.
 *
 * Usage examples:
 *
 *   # Dry-run — show what would be deleted (no changes made)
 *   php artisan scorm:purge-registrations --dry-run
 *
 *   # Delete all registrations older than 30 days
 *   php artisan scorm:purge-registrations --older-than=30
 *
 *   # Delete only completed/passed registrations
 *   php artisan scorm:purge-registrations --status=passed --status=completed
 *
 *   # Delete ALL local registrations (free up SCORM Cloud slots in dev)
 *   php artisan scorm:purge-registrations --all
 */
class PurgeScormRegistrations extends Command
{
    protected $signature = 'scorm:purge-registrations
        {--older-than=  : Delete registrations created more than N days ago}
        {--status=*     : Only delete registrations with these statuses (e.g. passed, completed, unknown)}
        {--all          : Delete every registration in the local DB}
        {--dry-run      : Show what would be deleted without making any changes}';

    protected $description = 'Delete SCORM Cloud registrations to free up account slots';

    public function __construct(private readonly ScormCloudService $scorm)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $dryRun    = $this->option('dry-run');
        $all       = $this->option('all');
        $olderThan = $this->option('older-than');
        $statuses  = $this->option('status');

        if (!$all && !$olderThan && empty($statuses)) {
            $this->error('Specify at least one filter: --all, --older-than=N, or --status=<status>');
            $this->line('Run with --dry-run first to preview what will be deleted.');
            return self::FAILURE;
        }

        $query = CourseRegistration::query();

        if (!$all) {
            if ($olderThan) {
                $query->where('created_at', '<', now()->subDays((int) $olderThan));
            }
            if (!empty($statuses)) {
                $query->whereIn('completion_status', $statuses);
            }
        }

        $registrations = $query->get();

        if ($registrations->isEmpty()) {
            $this->info('No registrations matched the given filters.');
            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Registration ID', 'Course ID', 'Status', 'Created At'],
            $registrations->map(fn ($r) => [
                $r->id,
                $r->registration_id,
                $r->course_id,
                $r->completion_status,
                $r->created_at->format('Y-m-d H:i'),
            ])
        );

        $count = $registrations->count();
        $this->line("Found {$count} registration(s).");

        if ($dryRun) {
            $this->warn('[DRY RUN] No changes made. Remove --dry-run to execute.');
            return self::SUCCESS;
        }

        if (!$this->confirm("Delete these {$count} registration(s) from SCORM Cloud AND the local database?")) {
            $this->info('Aborted.');
            return self::SUCCESS;
        }

        $deleted = 0;
        $failed  = 0;

        foreach ($registrations as $reg) {
            try {
                $this->scorm->deleteRegistration($reg->registration_id);
                $reg->chapterTracking()->delete();
                $reg->delete();
                $deleted++;
                $this->line("  ✓ Deleted: {$reg->registration_id}");
            } catch (\Throwable $e) {
                $failed++;
                $this->warn("  ✗ Failed to delete {$reg->registration_id}: {$e->getMessage()}");
                Log::warning('PurgeScormRegistrations: delete failed', [
                    'registrationId' => $reg->registration_id,
                    'error'          => $e->getMessage(),
                ]);
            }
        }

        $this->info("Done. Deleted: {$deleted}, Failed: {$failed}");
        return self::SUCCESS;
    }
}
