<?php

namespace App\Support;

use App\Models\Delivery;
use App\Models\Notification;
use App\Models\Project;
use App\Models\Subscriber;
use App\Models\UsageDaily;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class NotificationDispatcher
{
    public function __construct(protected WebhookDispatcher $webhooks)
    {
    }

    /**
     * Queue and process a notification synchronously against the demo transport.
     *
     * @return array{notification: Notification, units: int}
     */
    public function send(Project $project, array $data, ?int $userId = null): array
    {
        $platforms = array_values(array_filter($data['platforms'] ?? ['web']));
        $targetType = $data['target_type'] ?? 'all';
        $targetValue = $data['target_value'] ?? null;

        $query = Subscriber::query()
            ->where('project_id', $project->id)
            ->where('status', 'active')
            ->whereIn('platform', $platforms);

        if ($targetType === 'segment' && $targetValue) {
            $query->where(function ($q) use ($targetValue) {
                $q->where('platform', $targetValue)
                    ->orWhereJsonContains('tags', $targetValue);
            });
        }

        if ($targetType === 'individual' && $targetValue) {
            $query->where('external_id', $targetValue);
        }

        $recipients = $query->get();
        $count = $recipients->count();

        if ($count === 0) {
            throw new RuntimeException('No active subscribers match this audience.');
        }

        $today = UsageDaily::query()->firstOrCreate(
            ['project_id' => $project->id, 'date' => now()->startOfDay()],
            ['units' => 0, 'accepted' => 0, 'failed' => 0, 'notifications_count' => 0]
        );

        $limit = $project->daily_limit ?: config('mira.daily_free_units', 1000);
        if ($today->units + $count > $limit) {
            throw new RuntimeException(sprintf('Daily quota exceeded: %s units requested, %s remaining.', number_format($count), number_format(max(0, $limit - $today->units))));
        }

        return DB::transaction(function () use ($project, $data, $platforms, $targetType, $targetValue, $recipients, $count, $today, $userId) {
            $notification = Notification::query()->create([
                'project_id' => $project->id,
                'title' => $data['title'],
                'body' => $data['body'],
                'url' => $data['url'] ?? null,
                'status' => 'processing',
                'target_type' => $targetType,
                'target_value' => $targetValue,
                'audience' => $data['audience'] ?? 'All subscribers',
                'platforms' => array_map([$this, 'platformLabel'], $platforms),
                'total' => $count,
                'pending' => $count,
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'started_at' => now(),
                'created_by' => $userId,
            ]);

            $accepted = 0;
            $failed = 0;

            foreach ($recipients as $index => $subscriber) {
                // Demo transport: deterministic success with a small failure rate.
                $isFailure = ($index % 47) === 46;
                $status = $isFailure ? 'failed' : 'accepted';
                $isFailure ? $failed++ : $accepted++;

                Delivery::query()->create([
                    'notification_id' => $notification->id,
                    'subscriber_id' => $subscriber->id,
                    'platform' => $subscriber->platform,
                    'provider' => $subscriber->provider ?: $this->providerFor($subscriber->platform),
                    'status' => $status,
                    'provider_message_id' => 'msg_'.Str::lower(Str::random(16)),
                    'error_code' => $isFailure ? 'UNREGISTERED' : null,
                    'error_message' => $isFailure ? 'Provider reported the token as unregistered.' : null,
                    'attempts' => $isFailure ? 2 : 1,
                    'accepted_at' => $isFailure ? null : now(),
                    'failed_at' => $isFailure ? now() : null,
                ]);

                $subscriber->increment('notifications_count');
            }

            $notification->update([
                'status' => $failed > 0 && $accepted === 0 ? 'failed' : 'completed',
                'accepted' => $accepted,
                'failed' => $failed,
                'pending' => 0,
                'completed_at' => now(),
            ]);

            $today->increment('units', $count);
            $today->increment('accepted', $accepted);
            $today->increment('failed', $failed);
            $today->increment('notifications_count');

            $this->webhooks->dispatch($project->id, 'notification.completed', [
                'id' => $notification->uuid,
                'title' => $notification->title,
                'total' => $notification->total,
                'accepted' => $notification->accepted,
                'failed' => $notification->failed,
            ]);

            return ['notification' => $notification->fresh(), 'units' => $count];
        });
    }

    protected function providerFor(string $platform): string
    {
        return match ($platform) {
            'android' => 'FCM',
            'ios' => 'APNs',
            default => 'Web Push',
        };
    }

    protected function platformLabel(string $platform): string
    {
        return match ($platform) {
            'android' => 'Android · FCM',
            'ios' => 'iOS · APNs',
            default => 'Web Push',
        };
    }
}
