<?php

namespace App\Providers;

use App\Services\ReportExportService;
use App\Services\ScormCloudService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Singleton services — one HTTP client per request lifecycle
        $this->app->singleton(ScormCloudService::class);
        $this->app->singleton(ReportExportService::class);
    }

    public function boot(): void
    {
        // Custom rate limiter for the SCORM API routes
        RateLimiter::for('scorm-api', function (Request $request) {
            $limit = config('scorm.rate_limit_per_minute', 30);
            return Limit::perMinute($limit)->by($request->ip());
        });
    }
}
