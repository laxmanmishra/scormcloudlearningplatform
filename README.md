# SCORM Learning Platform

A production-ready Laravel 12 application that integrates with the **SCORM Cloud REST API v2** to deliver anonymous SCORM course access, automated reporting, and a seamless multi-chapter wrapper architecture.

---

## Table of Contents

1. [Architecture Overview](#architecture-overview)
2. [Tech Stack](#tech-stack)
3. [Quick Start](#quick-start)
4. [Configuration](#configuration)
5. [Database Schema](#database-schema)
6. [API Reference](#api-reference)
7. [SCORM Wrapper](#scorm-wrapper)
8. [Reporting Automation](#reporting-automation)
9. [Security](#security)
10. [Deployment Checklist](#deployment-checklist)

---

## Architecture Overview

```
┌─────────────────────────────────────────────────────────────────────┐
│                         Browser (Learner)                           │
│                                                                     │
│   ┌──────────────┐      ┌──────────────────────────────────────┐   │
│   │  welcome     │ POST │  /api/course/start                   │   │
│   │  (landing)   │─────▶│  • Generate guest-{uuid}             │   │
│   │              │      │  • Create SCORM Cloud registration   │   │
│   │              │◀─────│  • Return launch URL                 │   │
│   └──────────────┘      └──────────────────────────────────────┘   │
│          │                                                          │
│          ▼ redirect to SCORM launch URL                             │
│   ┌──────────────────────────────────────────────────────────────┐  │
│   │  SCORM Cloud — Articulate Rise course loads here             │  │
│   └──────────────────────────────────────────────────────────────┘  │
│                  OR                                                  │
│   ┌─────────────────────────────────┐                              │
│   │  /scorm-wrapper  (Laravel view) │                              │
│   │  ┌────────────────────────────┐ │                              │
│   │  │  wrapper.js (sequencer)    │ │                              │
│   │  │  scorm-api.js (API shim)   │ │                              │
│   │  │  ┌────────────────────┐   │ │                              │
│   │  │  │  <iframe>          │   │ │                              │
│   │  │  │  chapter1/index.html│  │ │                              │
│   │  │  │  chapter2/index.html│  │ │                              │
│   │  │  │  chapter3/index.html│  │ │                              │
│   │  │  └────────────────────┘   │ │                              │
│   │  └────────────────────────────┘ │                              │
│   └─────────────────────────────────┘                              │
└─────────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────────┐
│                      Laravel Backend                                │
│                                                                     │
│  ScormCloudService  ←→  SCORM Cloud REST API v2                    │
│  ReportExportService → CSV / Google Sheets / Email / Webhook        │
│  FetchScormReports (Artisan) — runs hourly via scheduler            │
│                                                                     │
│  MySQL / SQLite DB:                                                 │
│    guest_learners  ←──  course_registrations  ←──  chapter_tracking│
│    report_logs                                                      │
└─────────────────────────────────────────────────────────────────────┘
```

---

## Tech Stack

| Layer       | Technology                              |
|-------------|----------------------------------------|
| Backend     | PHP 8.2+, Laravel 12                   |
| Database    | SQLite (dev) / MySQL (production)      |
| HTTP Client | GuzzleHTTP 7                           |
| Cache       | Laravel Cache (file/Redis/DB)          |
| Queue       | Laravel Queue (database driver)        |
| Scheduler   | Laravel Schedule (cron)                |
| Reporting   | Google Sheets API v4, Laravel Mail     |
| SCORM API   | SCORM Cloud REST API v2                |

---

## Quick Start

```bash
# 1. Clone / copy the project
cd scromapp

# 2. Install dependencies
composer install

# 3. Configure environment
cp .env.example .env
php artisan key:generate

# 4. Edit .env — set SCORM_APP_ID, SCORM_SECRET_KEY, SCORM_DEFAULT_COURSE_ID

# 5. Run migrations
php artisan migrate

# 6. Start the development server
php artisan serve
```

Open http://localhost:8000 and click **Start Course**.

---

## Configuration

All SCORM-specific settings live in `config/scorm.php` and are driven by `.env` variables:

| Variable                    | Description                                          | Default                              |
|-----------------------------|------------------------------------------------------|--------------------------------------|
| `SCORM_APP_ID`              | SCORM Cloud Application ID                           | —                                    |
| `SCORM_SECRET_KEY`          | SCORM Cloud Secret Key                               | —                                    |
| `SCORM_BASE_URL`            | SCORM Cloud API base URL                             | `https://cloud.scorm.com/api/v2`     |
| `SCORM_DEFAULT_COURSE_ID`   | Course used when none is specified                   | —                                    |
| `SCORM_LAUNCH_LINK_TTL`     | Minutes before launch URL expires                    | `120`                                |
| `SCORM_REDIRECT_ON_EXIT_URL`| URL learner is sent to after closing the course      | `{APP_URL}/course-complete`          |
| `SCORM_REGISTRATION_CACHE_TTL` | Seconds to cache progress reports               | `3600`                               |
| `SCORM_RATE_LIMIT`          | Max API calls per minute per IP                      | `30`                                 |
| `GOOGLE_SHEETS_ENABLED`     | Enable Google Sheets export                          | `false`                              |
| `GOOGLE_SPREADSHEET_ID`     | Target spreadsheet ID                                | —                                    |
| `GOOGLE_CREDENTIALS_PATH`   | Path to service-account JSON credentials             | `storage/app/google/credentials.json`|
| `REPORT_EMAIL_ENABLED`      | Send email report summaries                          | `false`                              |
| `REPORT_EMAIL_RECIPIENTS`   | Comma-separated recipient addresses                  | —                                    |
| `REPORT_WEBHOOK_ENABLED`    | Enable webhook delivery (Zapier / n8n)               | `false`                              |
| `REPORT_WEBHOOK_URL`        | Webhook target URL                                   | —                                    |
| `REPORT_WEBHOOK_SECRET`     | HMAC-SHA256 signing secret                           | —                                    |

### Getting SCORM Cloud Credentials

1. Sign in to [SCORM Cloud](https://cloud.scorm.com)
2. Go to **Applications → Your Application → API Credentials**
3. Copy **App ID** and **Secret Key**
4. Upload your SCORM package and copy its **Course ID**

---

## Database Schema

```
guest_learners
──────────────
id               bigint PK
guest_id         varchar UNIQUE        "guest-{uuid}"
session_token    varchar(64) UNIQUE    Short-lived auth token
ip_address       varchar(45)
user_agent       varchar
last_activity_at timestamp
created_at / updated_at

course_registrations
────────────────────
id                    bigint PK
guest_learner_id      FK → guest_learners
registration_id       varchar UNIQUE       SCORM Cloud reg ID
course_id             varchar
launch_url            varchar(2048)
launch_url_expires_at timestamp
completion_status     enum(unknown|incomplete|completed|passed|failed)
score                 tinyint(0-100)
total_seconds_tracked int
completed_at          timestamp
last_synced_at        timestamp

chapter_tracking
────────────────
id                  bigint PK
registration_id     FK → course_registrations
chapter_index       tinyint (0-based)
chapter_identifier  varchar
lesson_status       varchar
seconds_spent       int
scorm_location      varchar(500)
started_at          timestamp
completed_at        timestamp

report_logs
───────────
id               bigint PK
job_id           varchar
type             enum(google_sheets|email|webhook|csv)
status           enum(pending|running|success|failed)
records_exported int
error_message    text
output_path      varchar
started_at / finished_at  timestamp
```

---

## API Reference

### `POST /api/course/start`

Creates a guest learner and SCORM Cloud registration, returns a launch URL.

**Request body (JSON):**
```json
{ "course_id": "optional-override" }
```

**Response 201:**
```json
{
  "success": true,
  "data": {
    "guest_id":        "guest-550e8400-e29b-...",
    "session_token":   "Abc123...(64 chars)",
    "registration_id": "reg-550e8400-...",
    "launch_url":      "https://cloud.scorm.com/...",
    "expires_in":      7200
  }
}
```

---

### `POST /api/course/resume`

Get a fresh launch URL for an existing registration.

**Request body:**
```json
{
  "session_token":   "Abc123...",
  "registration_id": "reg-uuid"
}
```

---

### `GET /api/course/progress/{registrationId}?session_token=`

Fetch progress from SCORM Cloud and sync to local DB.

**Response:**
```json
{
  "data": {
    "completion_status": "passed",
    "score": 87,
    "total_minutes": 42.5
  }
}
```

---

### `POST /api/course/chapter-progress`

Called by wrapper.js to record per-chapter time and status.

```json
{
  "session_token":      "...",
  "registration_id":    "reg-uuid",
  "chapter_index":      0,
  "chapter_identifier": "chapter-1",
  "lesson_status":      "completed",
  "seconds_spent":      900,
  "completed":          true
}
```

---

### `GET /api/reports/summary?course_id=`

Returns aggregate stats from local DB.

---

### `GET /api/reports/export/csv?course_id=`

Streams a CSV download (live from SCORM Cloud).

---

### `POST /api/reports/push/google-sheets`

Triggers an immediate Google Sheets push.

---

### `POST /api/webhook/scorm`

SCORM Cloud postback endpoint. Set this URL in SCORM Cloud's **Webhook** settings.
Validates `X-SCORM-Signature` HMAC if `REPORT_WEBHOOK_SECRET` is set.

---

## SCORM Wrapper

The wrapper delivers multiple SCOs as a single seamless course.

### File Structure
```
public/scorm-wrapper/
├── scorm-api.js          — SCORM 1.2 + 2004 API shim
├── wrapper.js            — Chapter sequencer
└── chapters/
    ├── chapter1/index.html   — Replace with your Rise export
    ├── chapter2/index.html
    └── chapter3/index.html
```

### Replacing Stub Chapters with Articulate Rise

1. Export your Rise course as **SCORM 1.2** or **SCORM 2004** (Web format)
2. Extract to `public/scorm-wrapper/chapters/chapter1/`
3. The wrapper automatically detects `cmi.completion_status = completed` and advances to the next chapter

### Chapter Sequencing Flow

```
wrapper.js loads chapter1/index.html
  ↓
scorm-api.js intercepts SetValue('cmi.completion_status', 'completed')
  ↓
wrapper.js calls onChapterComplete()
  ↓
POST /api/course/chapter-progress (records time spent)
  ↓
3-second transition overlay
  ↓
wrapper.js loads chapter2/index.html
  (... repeat ...)
  ↓
wrapper.js calls onCourseComplete()
  ↓
Redirect to /course-complete
```

### Adding More Chapters

Edit `resources/views/scorm-wrapper.blade.php` — add entries to the `chapters` array in `WrapperConfig`.

---

## Reporting Automation

### Manual Run

```bash
# Fetch all registrations, save CSV
php artisan scorm:fetch-reports

# Specific course, push to all destinations
php artisan scorm:fetch-reports --course=course-123 --export=csv,sheets,email,webhook

# Limit records
php artisan scorm:fetch-reports --limit=500
```

### Automatic Schedule

The scheduler runs `scorm:fetch-reports` **every hour**. Add this cron to your server:

```
* * * * * cd /var/www/scromapp && php artisan schedule:run >> /dev/null 2>&1
```

### Google Sheets Setup

1. Create a [Google Cloud Service Account](https://console.cloud.google.com/iam-admin/serviceaccounts)
2. Enable the **Google Sheets API**
3. Download the JSON credentials file
4. Place it at the path set in `GOOGLE_CREDENTIALS_PATH`
5. Share your Google Sheet with the service account email
6. Set `GOOGLE_SHEETS_ENABLED=true` in `.env`

### Email Setup

Configure standard Laravel mail (`MAIL_*` variables) and set:
```
REPORT_EMAIL_ENABLED=true
REPORT_EMAIL_RECIPIENTS=admin@company.com,trainer@company.com
```

---

## Security

| Measure                    | Implementation                                                      |
|----------------------------|---------------------------------------------------------------------|
| API credentials            | Stored in `.env`, never in code or version control                  |
| Rate limiting              | `throttle:scorm-api` — 30 req/min per IP (configurable)            |
| Session tokens             | 64-char random string; used to authorise resume/progress endpoints |
| Webhook validation         | HMAC-SHA256 signature on `X-SCORM-Signature` header                |
| CSRF                       | Webhook endpoint explicitly exempted; all other routes protected    |
| Registration caching       | Progress cached for 1 hour; busted on webhook receipt              |
| SCORM Cloud credentials    | HTTP Basic Auth over HTTPS only                                     |

---

## Deployment Checklist

- [ ] Set `APP_ENV=production` and `APP_DEBUG=false`
- [ ] Set a strong `APP_KEY`
- [ ] Configure MySQL in `.env` (`DB_CONNECTION=mysql`)
- [ ] Run `php artisan migrate --force`
- [ ] Set `SCORM_APP_ID`, `SCORM_SECRET_KEY`, `SCORM_DEFAULT_COURSE_ID`
- [ ] Configure `APP_URL` to your production domain
- [ ] Set up the cron job for `schedule:run`
- [ ] Configure queue worker: `php artisan queue:work`
- [ ] Set up Redis for caching (`CACHE_STORE=redis`)
- [ ] Upload your Rise SCO zips to `public/scorm-wrapper/chapters/`
- [ ] Register SCORM Cloud webhook pointing to `https://yourdomain.com/api/webhook/scorm`
- [ ] Run `php artisan config:cache && php artisan route:cache`
- [ ] Set file permissions: `storage/` and `bootstrap/cache/` must be writable

---

## Project Structure

```
app/
├── Console/Commands/
│   └── FetchScormReports.php      Artisan command for scheduled reports
├── Http/Controllers/Api/
│   ├── CourseController.php       Course launch, resume, progress, chapter tracking
│   ├── ReportController.php       Summary, CSV export, Google Sheets push
│   └── WebhookController.php      SCORM Cloud postback handler
├── Models/
│   ├── GuestLearner.php
│   ├── CourseRegistration.php
│   ├── ChapterTracking.php
│   └── ReportLog.php
├── Providers/
│   └── AppServiceProvider.php     Singletons + rate limiter registration
└── Services/
    ├── ScormCloudService.php       Full SCORM Cloud REST API v2 client
    └── ReportExportService.php     CSV / Google Sheets / Email / Webhook export

config/
└── scorm.php                      All SCORM configuration

database/migrations/
├── ..._create_guest_learners_table.php
├── ..._create_course_registrations_table.php
├── ..._create_chapter_tracking_table.php
└── ..._create_report_logs_table.php

public/scorm-wrapper/
├── scorm-api.js                   SCORM 1.2 + 2004 API shim
├── wrapper.js                     Chapter sequencer
└── chapters/
    ├── chapter1/index.html
    ├── chapter2/index.html
    └── chapter3/index.html

resources/views/
├── welcome.blade.php              Landing page / Start Course button
├── scorm-wrapper.blade.php        Wrapper player UI
└── course-complete.blade.php      Completion page

routes/
├── api.php                        All API routes
├── web.php                        Web routes (landing, wrapper, complete)
└── console.php                    Artisan commands + scheduler
```
