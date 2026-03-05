<?php

namespace App\Services;

use App\Models\ReportLog;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Orchestrates exporting SCORM progress reports to multiple destinations:
 *  - CSV file (local disk)
 *  - Google Sheets
 *  - Email (HTML summary)
 *  - Webhook (JSON POST)
 */
class ReportExportService
{
    // -------------------------------------------------------------------------
    // CSV
    // -------------------------------------------------------------------------

    /**
     * Save rows as a CSV to storage/app/reports/ and return the path.
     */
    public function saveCsv(array $rows, ?ReportLog $log = null): string
    {
        $filename = 'reports/scorm-' . now()->format('Y-m-d-His') . '.csv';

        Storage::disk('local')->makeDirectory('reports');

        $handle = fopen('php://temp', 'r+');

        if (!empty($rows)) {
            fputcsv($handle, array_keys($rows[0]));
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        Storage::disk('local')->put($filename, $csv);

        if ($log) {
            $log->update([
                'status'           => 'success',
                'records_exported' => count($rows),
                'output_path'      => $filename,
                'finished_at'      => now(),
            ]);
        }

        Log::info("Report CSV saved: {$filename}", ['rows' => count($rows)]);

        return $filename;
    }

    // -------------------------------------------------------------------------
    // Google Sheets
    // -------------------------------------------------------------------------

    /**
     * Append rows to the configured Google Sheet.
     *
     * Requires google/apiclient to be installed and a service-account credentials
     * JSON file at config('scorm.reporting.google_sheets.credentials_path').
     */
    public function pushToGoogleSheets(array $rows, ?ReportLog $log = null): void
    {
        if (!class_exists(\Google\Client::class)) {
            throw new \RuntimeException('google/apiclient is not installed. Run: composer require google/apiclient');
        }

        $credPath      = config('scorm.reporting.google_sheets.credentials_path');
        $spreadsheetId = config('scorm.reporting.google_sheets.spreadsheet_id');
        $sheetName     = config('scorm.reporting.google_sheets.sheet_name', 'SCORM Reports');

        if (!file_exists($credPath)) {
            throw new \RuntimeException("Google credentials file not found at: {$credPath}");
        }

        $client = new \Google\Client();
        $client->setAuthConfig($credPath);
        $client->addScope(\Google\Service\Sheets::SPREADSHEETS);

        $service = new \Google\Service\Sheets($client);

        // Build value rows: header + data
        $values = [];
        if (!empty($rows)) {
            $values[] = array_keys($rows[0]);   // header row
            foreach ($rows as $row) {
                $values[] = array_values($row);
            }
        }

        $body = new \Google\Service\Sheets\ValueRange(['values' => $values]);

        $service->spreadsheets_values->append(
            $spreadsheetId,
            $sheetName,
            $body,
            ['valueInputOption' => 'RAW']
        );

        if ($log) {
            $log->update([
                'status'           => 'success',
                'records_exported' => count($rows),
                'finished_at'      => now(),
            ]);
        }

        Log::info('Report pushed to Google Sheets', [
            'spreadsheet_id' => $spreadsheetId,
            'rows'           => count($rows),
        ]);
    }

    // -------------------------------------------------------------------------
    // Email
    // -------------------------------------------------------------------------

    /**
     * Send an HTML email summary to configured recipients.
     */
    public function sendEmailReport(array $rows, ?ReportLog $log = null): void
    {
        $recipients = config('scorm.reporting.email.recipients', []);

        if (empty($recipients)) {
            throw new \RuntimeException('No email recipients configured (REPORT_EMAIL_RECIPIENTS).');
        }

        $total     = count($rows);
        $completed = count(array_filter($rows, fn ($r) => in_array($r['completion_status'], ['completed', 'passed'])));
        $rate      = $total > 0 ? round(($completed / $total) * 100, 1) : 0;

        $subject = 'SCORM Progress Report – ' . now()->format('Y-m-d H:i');

        $html = $this->buildEmailHtml($rows, $total, $completed, $rate);

        foreach ($recipients as $recipient) {
            Mail::html($html, function ($message) use ($recipient, $subject) {
                $message->to(trim($recipient))
                        ->subject($subject)
                        ->from(config('mail.from.address'), config('mail.from.name'));
            });
        }

        if ($log) {
            $log->update([
                'status'           => 'success',
                'records_exported' => $total,
                'finished_at'      => now(),
            ]);
        }

        Log::info('Report email sent', ['recipients' => count($recipients), 'rows' => $total]);
    }

    // -------------------------------------------------------------------------
    // Webhook
    // -------------------------------------------------------------------------

    /**
     * POST rows to the configured webhook URL (e.g. Zapier / n8n).
     */
    public function pushWebhook(array $rows, ?ReportLog $log = null): void
    {
        $url    = config('scorm.reporting.webhook.url');
        $secret = config('scorm.reporting.webhook.secret');

        if (empty($url)) {
            throw new \RuntimeException('REPORT_WEBHOOK_URL is not configured.');
        }

        $payload   = json_encode(['generated_at' => now()->toIso8601String(), 'rows' => $rows]);
        $signature = $secret ? hash_hmac('sha256', $payload, $secret) : null;

        $headers = ['Content-Type: application/json'];
        if ($signature) {
            $headers[] = "X-SCORM-Signature: {$signature}";
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
        ]);

        $response   = curl_exec($ch);
        $httpCode   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError  = curl_error($ch);
        curl_close($ch);

        if ($curlError || $httpCode >= 400) {
            throw new \RuntimeException("Webhook delivery failed (HTTP {$httpCode}): {$curlError}");
        }

        if ($log) {
            $log->update([
                'status'           => 'success',
                'records_exported' => count($rows),
                'finished_at'      => now(),
            ]);
        }

        Log::info('Report webhook delivered', ['url' => $url, 'rows' => count($rows), 'status' => $httpCode]);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function buildEmailHtml(array $rows, int $total, int $completed, float $rate): string
    {
        $date     = now()->format('Y-m-d H:i');
        $rowsHtml = '';

        foreach (array_slice($rows, 0, 200) as $row) {
            $rowsHtml .= '<tr>';
            foreach ($row as $cell) {
                $rowsHtml .= '<td style="border:1px solid #ddd;padding:6px 10px;">' . htmlspecialchars((string)($cell ?? '')) . '</td>';
            }
            $rowsHtml .= '</tr>';
        }

        $headers = '';
        if (!empty($rows)) {
            foreach (array_keys($rows[0]) as $key) {
                $headers .= '<th style="background:#2563eb;color:#fff;padding:8px 10px;text-align:left;">' . htmlspecialchars($key) . '</th>';
            }
        }

        return <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><title>SCORM Report</title></head>
<body style="font-family:Arial,sans-serif;color:#333;margin:0;padding:20px;">
  <h2 style="color:#2563eb;">SCORM Progress Report</h2>
  <p>Generated: {$date}</p>
  <table style="border-collapse:collapse;margin-bottom:20px;">
    <tr><td style="padding:4px 12px 4px 0;font-weight:bold;">Total Registrations:</td><td>{$total}</td></tr>
    <tr><td style="padding:4px 12px 4px 0;font-weight:bold;">Completed:</td><td>{$completed}</td></tr>
    <tr><td style="padding:4px 12px 4px 0;font-weight:bold;">Completion Rate:</td><td>{$rate}%</td></tr>
  </table>
  <table style="border-collapse:collapse;width:100%;font-size:13px;">
    <thead><tr>{$headers}</tr></thead>
    <tbody>{$rowsHtml}</tbody>
  </table>
  <p style="color:#999;font-size:12px;">Showing up to 200 rows. Download CSV for full data.</p>
</body>
</html>
HTML;
    }
}
