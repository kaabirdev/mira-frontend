<?php

namespace App\Support;

use App\Models\EmailLog;
use App\Models\EmailTemplate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class MailTemplates
{
    /**
     * Base variables available to every template.
     */
    public static function data(array $extra = []): array
    {
        return array_merge([
            'app_name' => (string) mira_setting('site.name', config('app.name', 'Mira')),
            'company' => (string) mira_setting('site.company', 'LazyTown'),
            'support_email' => (string) mira_setting('site.email', 'support@mira.local'),
            'app_url' => rtrim((string) config('app.url'), '/'),
            'dashboard_url' => url('/app'),
            'docs_url' => url(page_path('docs')),
            'year' => date('Y'),
        ], $extra);
    }

    /**
     * Placeholder values used by the admin preview and test sends.
     */
    public static function sampleData(array $extra = []): array
    {
        return static::data(array_merge([
            'name' => 'Kabir Sharma',
            'first_name' => 'Kabir',
            'email' => 'kabir@acme.dev',
            'project' => 'Acme Production',
            'plan' => 'Free',
            'role' => 'Administrator',
            'action_url' => url('/app'),
            'reset_url' => url('/reset-password/example-token?email=kabir%40acme.dev'),
            'verify_url' => url('/app'),
            'expires_in' => '60 minutes',
            'usage' => '812',
            'limit' => '1,000',
            'remaining' => '188',
            'percent' => '81%',
            'notification_title' => 'Weekly digest',
            'notification_id' => 'ntf_01JCH4K9X2',
            'subscriber_id' => 'sub_9f2c4a81',
            'key_name' => 'Production secret',
            'key_prefix' => 'mira_sk_live_9f2c…a81b',
            'webhook_url' => 'https://example.com/webhooks/mira',
            'invoice_number' => 'INV-2026-1042',
            'amount' => '$29.00',
            'currency' => 'USD',
            'date' => now()->format('F j, Y'),
            'ip_address' => '203.0.113.24',
            'browser' => 'Chrome 131 on macOS',
            'backup_file' => 'mira-'.now()->format('Ymd-His').'.sqlite',
            'task' => 'maintenance',
            'status' => 'success',
            'message' => 'Your account is ready to use.',
        ], $extra));
    }

    public static function find(string $key): ?EmailTemplate
    {
        return EmailTemplate::query()->where('key', $key)->first();
    }

    /**
     * Render an enabled template by key. Returns null when the template is missing
     * or disabled, so callers can fall back to a built-in notification.
     *
     * @return array{subject: string, html: string, template: EmailTemplate}|null
     */
    public static function render(string $key, array $data = []): ?array
    {
        $template = static::find($key);

        if (! $template || ! $template->is_enabled) {
            return null;
        }

        return static::renderTemplate($template, $data);
    }

    /**
     * @return array{subject: string, html: string, template: EmailTemplate}
     */
    public static function renderTemplate(EmailTemplate $template, array $data = []): array
    {
        $data = static::data($data);

        $subject = trim(static::interpolate($template->subject, $data, false));
        $body = static::interpolate($template->body, $data);

        if (! preg_match('/<html[\s>]/i', $body)) {
            $body = static::layout($template->name, $subject, $body);
        }

        return ['subject' => $subject, 'html' => $body, 'template' => $template];
    }

    /**
     * Send a template email and record the attempt. Never throws, so registration
     * and password resets keep working when the mail transport is unavailable.
     */
    public static function send(string $key, string $to, array $data = []): bool
    {
        $rendered = static::render($key, $data);

        if (! $rendered) {
            return false;
        }

        return static::deliver($rendered, $to, $key);
    }

    public static function sendTemplate(EmailTemplate $template, string $to, array $data = []): bool
    {
        return static::deliver(static::renderTemplate($template, $data), $to, $template->key);
    }

    /**
     * @param  array{subject: string, html: string, template: EmailTemplate}  $rendered
     */
    protected static function deliver(array $rendered, string $to, string $key): bool
    {
        $fromAddress = trim((string) mira_setting('email.from_address', ''));
        $fromName = trim((string) mira_setting('email.from_name', ''));

        try {
            Mail::html($rendered['html'], function ($message) use ($to, $rendered, $fromAddress, $fromName) {
                $message->to($to)->subject($rendered['subject']);

                if ($fromAddress !== '') {
                    $message->from($fromAddress, $fromName !== '' ? $fromName : null);
                }
            });

            EmailLog::query()->create([
                'to_email' => $to,
                'template_key' => $key,
                'subject' => $rendered['subject'],
                'status' => 'sent',
                'created_at' => now(),
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Mail template send failed.', [
                'template' => $key,
                'to' => $to,
                'error' => $e->getMessage(),
            ]);

            EmailLog::query()->create([
                'to_email' => $to,
                'template_key' => $key,
                'subject' => $rendered['subject'],
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 2000),
                'created_at' => now(),
            ]);

            return false;
        }
    }

    protected static function interpolate(string $text, array $data, bool $escape = true): string
    {
        return (string) preg_replace_callback('/\{\{\s*([a-zA-Z0-9_.]+)\s*\}\}/', function (array $match) use ($data, $escape) {
            $value = $data[$match[1]] ?? '';

            if (! is_scalar($value)) {
                return '';
            }

            $value = (string) $value;

            return $escape ? htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $value;
        }, $text);
    }

    /**
     * Email-client-safe wrapper for templates that store only the inner content.
     */
    public static function layout(string $heading, string $subject, string $body): string
    {
        $appName = e((string) mira_setting('site.name', config('app.name', 'Mira')));
        $company = e((string) mira_setting('site.company', 'LazyTown'));
        $support = e((string) mira_setting('site.email', 'support@mira.local'));
        $siteUrl = e(rtrim((string) config('app.url'), '/'));
        $year = date('Y');
        $headingHtml = e($heading);
        $preheader = e($subject);

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$preheader}</title>
</head>
<body style="margin:0;padding:0;background:#f4f6f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">{$preheader}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f9;padding:28px 12px;">
  <tr>
    <td align="center">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;background:#ffffff;border:1px solid #e5e9f0;border-radius:14px;overflow:hidden;">
        <tr>
          <td style="padding:22px 28px;border-bottom:1px solid #eef2f7;">
            <a href="{$siteUrl}" style="text-decoration:none;color:#0f172a;font-size:19px;font-weight:700;letter-spacing:-0.02em;">{$appName}</a>
          </td>
        </tr>
        <tr>
          <td style="padding:28px 28px 8px;">
            <p style="margin:0 0 18px;font-size:12px;font-weight:600;letter-spacing:0.08em;text-transform:uppercase;color:#64748b;">{$headingHtml}</p>
            <div style="font-size:15px;line-height:1.65;color:#334155;">{$body}</div>
          </td>
        </tr>
        <tr>
          <td style="padding:24px 28px 28px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #eef2f7;">
              <tr>
                <td style="padding-top:18px;font-size:12px;line-height:1.6;color:#94a3b8;">
                  &copy; {$year} {$company}. All rights reserved.<br>
                  Questions? Contact <a href="mailto:{$support}" style="color:#2563eb;text-decoration:none;">{$support}</a>.
                </td>
              </tr>
            </table>
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>
HTML;
    }
}
