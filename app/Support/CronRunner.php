<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\CronRun;
use App\Models\Delivery;
use App\Models\EmailLog;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CronRunner
{
    public const TASKS = [
        'maintenance' => [
            'label' => 'Prune old records',
            'description' => 'Delete deliveries, webhook attempts, audit rows, reset tokens and email logs past their retention window.',
        ],
        'backup' => [
            'label' => 'Database backup',
            'description' => 'Write a database snapshot to storage/app/backups and prune copies past the retention window.',
        ],
        'cache' => [
            'label' => 'Rebuild caches',
            'description' => 'Flush page, settings and navigation caches after bulk content changes.',
        ],
        'billing' => [
            'label' => 'Billing reconciliation',
            'description' => 'Expire abandoned checkouts, reconcile pending gateway payments and downgrade lapsed subscriptions.',
        ],
    ];

    public static function run(string $task): CronRun
    {
        $started = microtime(true);
        $status = 'success';

        try {
            $output = static::execute($task);
        } catch (\Throwable $e) {
            $status = 'failed';
            $output = $e->getMessage();
            report($e);
        }

        return CronRun::query()->create([
            'task' => $task,
            'status' => $status,
            'output' => mb_substr($output, 0, 5000),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'ran_at' => now(),
        ]);
    }

    /**
     * @return array<int, CronRun>
     */
    public static function runAll(): array
    {
        return array_map(fn (string $task) => static::run($task), array_keys(self::TASKS));
    }

    public static function lastRun(string $task): ?CronRun
    {
        return CronRun::query()->where('task', $task)->latest('id')->first();
    }

    protected static function execute(string $task): string
    {
        return match ($task) {
            'maintenance' => static::maintenance(),
            'backup' => static::backup(),
            'cache' => static::cache(),
            'billing' => static::billing(),
            default => throw new RuntimeException('Unknown task: '.$task),
        };
    }

    protected static function maintenance(): string
    {
        $deliveryDays = max(1, (int) mira_setting('maintenance.delivery_retention_days', 90));
        $webhookDays = max(1, (int) mira_setting('maintenance.webhook_retention_days', 30));
        $auditDays = max(1, (int) mira_setting('maintenance.audit_retention_days', 365));
        $emailDays = max(1, (int) mira_setting('maintenance.email_log_retention_days', 60));

        $deliveries = Delivery::query()->where('created_at', '<', now()->subDays($deliveryDays))->delete();
        $webhooks = WebhookDelivery::query()->where('created_at', '<', now()->subDays($webhookDays))->delete();
        $audits = AuditLog::query()->where('created_at', '<', now()->subDays($auditDays))->delete();
        $emails = EmailLog::query()->where('created_at', '<', now()->subDays($emailDays))->delete();
        $tokens = DB::table('password_reset_tokens')->where('created_at', '<', now()->subHours(2))->delete();

        return sprintf(
            'Deleted %d deliveries, %d webhook attempts, %d audit rows, %d email logs and %d expired reset tokens.',
            $deliveries,
            $webhooks,
            $audits,
            $emails,
            $tokens
        );
    }

    protected static function backup(): string
    {
        $path = BackupService::writeDatabaseBackup();

        return 'Backup written to storage/app/backups/'.basename($path);
    }

    protected static function cache(): string
    {
        PageRepository::flush();
        Settings::flush();

        return 'Page, settings and navigation caches flushed.';
    }

    protected static function billing(): string
    {
        $result = app(\App\Support\Payments\PaymentService::class)->runMaintenance();

        return sprintf(
            'Expired %d unpaid checkouts, reconciled %d pending payments, expired %d subscriptions and downgraded %d projects.',
            $result['expired_payments'],
            $result['reconciled'],
            $result['expired_subscriptions'],
            $result['downgraded']
        );
    }
}
