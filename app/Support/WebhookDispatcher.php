<?php

namespace App\Support;

use App\Models\Webhook;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class WebhookDispatcher
{
    /**
     * Dispatch an event to every active webhook subscribed to it.
     */
    public function dispatch(int $projectId, string $event, array $payload, bool $force = false): int
    {
        $hooks = Webhook::query()
            ->where('project_id', $projectId)
            ->where('is_active', true)
            ->get();

        $sent = 0;

        foreach ($hooks as $hook) {
            if (! $force && ! in_array($event, $hook->events ?? [], true)) {
                continue;
            }

            $this->send($hook, $event, $payload);
            $sent++;
        }

        return $sent;
    }

    /**
     * Send one event to one webhook and record the delivery attempt.
     */
    protected function send(Webhook $hook, string $event, array $payload): WebhookDelivery
    {
        $delivery = WebhookDelivery::query()->create([
            'webhook_id' => $hook->id,
            'event' => $event,
            'payload' => $payload,
            'status' => 'pending',
            'attempts' => 0,
        ]);

        $start = microtime(true);
        $body = json_encode([
            'id' => 'evt_'.Str::lower(Str::random(18)),
            'event' => $event,
            'created_at' => now()->toIso8601String(),
            'data' => $payload,
        ], JSON_UNESCAPED_SLASHES);

        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $hook->secret);

        try {
            $response = Http::timeout(4)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Mira-Event' => $event,
                    'X-Mira-Timestamp' => (string) $timestamp,
                    'X-Mira-Signature' => 'sha256='.$signature,
                ])
                ->withBody($body, 'application/json')
                ->post($hook->url);

            $delivery->update([
                'status' => $response->successful() ? 'delivered' : 'failed',
                'response_code' => $response->status(),
                'attempts' => 1,
                'duration_ms' => (int) round((microtime(true) - $start) * 1000),
                'delivered_at' => $response->successful() ? now() : null,
                'error' => $response->successful() ? null : 'HTTP '.$response->status(),
            ]);

            $hook->update([
                'last_response_code' => $response->status(),
                'last_triggered_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $delivery->update([
                'status' => 'failed',
                'attempts' => 1,
                'duration_ms' => (int) round((microtime(true) - $start) * 1000),
                'error' => Str::limit($e->getMessage(), 400),
            ]);
            $hook->update(['last_triggered_at' => now()]);
        }

        return $delivery;
    }

    /**
     * Deliver a test event even when the endpoint is paused.
     */
    public function test(Webhook $hook): WebhookDelivery
    {
        return $this->send($hook, 'webhook.test', [
            'url' => $hook->url,
            'message' => 'This is a test event from Mira.',
        ]);
    }
}
