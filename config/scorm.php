<?php

return [

    /*
    |--------------------------------------------------------------------------
    | SCORM Cloud API Configuration
    |--------------------------------------------------------------------------
    |
    | SCORM Cloud REST API v2 credentials and base URL.
    | App ID and Secret Key are available in your SCORM Cloud account
    | under Applications > Your Application > API Credentials.
    |
    */

    'app_id'     => env('SCORM_APP_ID', ''),
    'secret_key' => env('SCORM_SECRET_KEY', ''),
    'base_url'   => env('SCORM_BASE_URL', 'https://cloud.scorm.com/api/v2'),
    'engine'     => env('SCORM_ENGINE', 'scorm2004'),

    /*
    |--------------------------------------------------------------------------
    | Course Settings
    |--------------------------------------------------------------------------
    */

    'default_course_id' => env('SCORM_DEFAULT_COURSE_ID', ''),

    // How long (minutes) a launch link stays valid
    'launch_link_ttl' => (int) env('SCORM_LAUNCH_LINK_TTL', 120),

    // Redirect the learner here when the course window closes
    'redirect_on_exit_url' => env('SCORM_REDIRECT_ON_EXIT_URL', '/course-complete'),

    /*
    |--------------------------------------------------------------------------
    | Registration Cache TTL (seconds)
    |--------------------------------------------------------------------------
    */

    'registration_cache_ttl' => (int) env('SCORM_REGISTRATION_CACHE_TTL', 3600),

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting
    |--------------------------------------------------------------------------
    */

    'rate_limit_per_minute' => (int) env('SCORM_RATE_LIMIT', 30),

    /*
    |--------------------------------------------------------------------------
    | Reporting
    |--------------------------------------------------------------------------
    */

    'reporting' => [
        'google_sheets' => [
            'enabled'         => env('GOOGLE_SHEETS_ENABLED', false),
            'spreadsheet_id'  => env('GOOGLE_SPREADSHEET_ID', ''),
            'credentials_path'=> env('GOOGLE_CREDENTIALS_PATH', storage_path('app/google/credentials.json')),
            'sheet_name'      => env('GOOGLE_SHEET_NAME', 'SCORM Reports'),
        ],

        'email' => [
            'enabled'    => env('REPORT_EMAIL_ENABLED', false),
            'recipients' => array_filter(explode(',', env('REPORT_EMAIL_RECIPIENTS', ''))),
        ],

        'webhook' => [
            'enabled' => env('REPORT_WEBHOOK_ENABLED', false),
            'url'     => env('REPORT_WEBHOOK_URL', ''),
            'secret'  => env('REPORT_WEBHOOK_SECRET', ''),
        ],
    ],
];
