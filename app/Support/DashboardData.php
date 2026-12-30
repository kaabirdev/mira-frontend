<?php

namespace App\Support;

use App\Models\ApiKey;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Plan;
use App\Models\Project;
use App\Models\Subscriber;
use App\Models\UsageDaily;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Support\Payments\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class DashboardData
{
    public static function for(User $user, ?int $activeProjectId = null): array
    {
        $projects = $user->projects()->orderBy('id')->get();

        if ($projects->isEmpty()) {
            $projects = collect([Project::query()->create([
                'user_id' => $user->id,
                'name' => 'My first project',
                'slug' => 'my-first-project',
                'environment' => 'live',
                'plan' => 'Free',
                'daily_limit' => config('mira.daily_free_units', 1000),
            ])]);
        }

        $project = $activeProjectId
            ? $projects->firstWhere('id', $activeProjectId)
            : $projects->first();

        $project ??= $projects->first();

        $projectPayload = $projects->map(function (Project $p) {
            $usage = UsageDaily::query()
                ->where('project_id', $p->id)
                ->where('date', now()->startOfDay())
                ->first();

            $platformCounts = Subscriber::query()
                ->where('project_id', $p->id)
                ->selectRaw('platform, count(*) as total')
                ->groupBy('platform')
                ->pluck('total', 'platform');

            return [
                'id' => 'prj_'.$p->id,
                'dbId' => $p->id,
                'name' => $p->name,
                'initials' => $p->initials,
                'env' => $p->environment,
                'plan' => $p->plan,
                'planExpiresAt' => $p->plan_expires_at?->toIso8601String(),
                'subscriptionStatus' => $p->subscription_status,
                'subscribers' => Subscriber::query()->where('project_id', $p->id)->count(),
                'active' => Subscriber::query()->where('project_id', $p->id)->where('status', 'active')->count(),
                'usedToday' => (int) ($usage->units ?? 0),
                'dailyLimit' => $p->daily_limit,
                'web' => (int) ($platformCounts['web'] ?? 0),
                'android' => (int) ($platformCounts['android'] ?? 0),
                'ios' => (int) ($platformCounts['ios'] ?? 0),
                'createdAt' => $p->created_at?->toIso8601String(),
            ];
        })->values()->all();

        $subscriberQuery = Subscriber::query()->where('project_id', $project->id);
        $notificationQuery = Notification::query()->where('project_id', $project->id);
        $deliveryQuery = Delivery::query()->whereHas('notification', fn ($q) => $q->where('project_id', $project->id));

        $activeSubscribers = (clone $subscriberQuery)->where('status', 'active')->count();
        $notificationsCount = (clone $notificationQuery)->count();
        $accepted = (int) (clone $notificationQuery)->sum('accepted');
        $failed = (int) (clone $notificationQuery)->sum('failed');
        $successRate = ($accepted + $failed) > 0 ? round(($accepted / ($accepted + $failed)) * 100, 2) : 100.0;

        $todayUsage = UsageDaily::query()
            ->where('project_id', $project->id)
            ->where('date', now()->startOfDay())
            ->first();
        $yesterdayUsage = UsageDaily::query()
            ->where('project_id', $project->id)
            ->where('date', now()->subDay()->startOfDay())
            ->first();

        $dailyLimit = $project->daily_limit ?: config('mira.daily_free_units', 1000);
        $quotaUsed = (int) ($todayUsage->units ?? 0);

        // 14-day delivery series
        $usageRows = UsageDaily::query()
            ->where('project_id', $project->id)
            ->where('date', '>=', now()->subDays(13)->startOfDay())
            ->get()
            ->keyBy(fn ($row) => $row->date->toDateString());

        $deliveriesSeries = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = now()->subDays($i);
            $row = $usageRows->get($day->toDateString());
            $acc = (int) ($row->accepted ?? 0);
            $fail = (int) ($row->failed ?? 0);
            $total = $acc + $fail;
            $deliveriesSeries[] = [
                'date' => $day->copy()->startOfDay()->toIso8601String(),
                'label' => $day->format('M j'),
                'accepted' => $acc,
                'failed' => $fail,
                'total' => $total,
                'successRate' => $total ? round(($acc / $total) * 100, 2) : 100,
            ];
        }

        // Subscriber growth (cumulative active subscribers at the end of each day)
        $subscribedDates = (clone $subscriberQuery)
            ->where('status', 'active')
            ->whereNotNull('subscribed_at')
            ->pluck('subscribed_at')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->countBy();

        $growthSeries = [];
        $runningBefore = (clone $subscriberQuery)
            ->where('status', 'active')
            ->where('subscribed_at', '<', now()->subDays(13)->startOfDay())
            ->count();
        $running = $runningBefore;
        for ($i = 13; $i >= 0; $i--) {
            $day = now()->subDays($i);
            $new = (int) ($subscribedDates[$day->toDateString()] ?? 0);
            $running += $new;
            $growthSeries[] = [
                'date' => $day->copy()->startOfDay()->toIso8601String(),
                'label' => $day->format('M j'),
                'value' => $running,
                'newSubscribers' => $new,
            ];
        }

        $newThisWeek = (clone $subscriberQuery)
            ->where('status', 'active')
            ->where('subscribed_at', '>=', now()->subDays(7))
            ->count();
        $newPrevWeek = (clone $subscriberQuery)
            ->where('status', 'active')
            ->whereBetween('subscribed_at', [now()->subDays(14), now()->subDays(7)])
            ->count();
        $subscribersChange = $newPrevWeek > 0 ? round((($newThisWeek - $newPrevWeek) / $newPrevWeek) * 100, 1) : 0.0;

        $platformCounts = (clone $subscriberQuery)
            ->where('status', 'active')
            ->selectRaw('platform, count(*) as total')
            ->groupBy('platform')
            ->pluck('total', 'platform');

        $platformSeries = [
            ['key' => 'web', 'label' => 'Web Push', 'value' => (int) ($platformCounts['web'] ?? 0), 'color' => '#2563eb'],
            ['key' => 'android', 'label' => 'Android · FCM', 'value' => (int) ($platformCounts['android'] ?? 0), 'color' => '#16a34a'],
            ['key' => 'ios', 'label' => 'iOS · APNs', 'value' => (int) ($platformCounts['ios'] ?? 0), 'color' => '#64748b'],
        ];

        $notifications = $notificationQuery->latestFirst()->get()->map(function (Notification $n) {
            return [
                'id' => $n->uuid,
                'title' => $n->title,
                'body' => $n->body,
                'url' => $n->url,
                'status' => $n->status,
                'target' => ['type' => $n->target_type, 'label' => $n->audience],
                'audience' => $n->audience,
                'createdAt' => $n->created_at?->toIso8601String(),
                'completedAt' => $n->completed_at?->toIso8601String(),
                'total' => $n->total,
                'accepted' => $n->accepted,
                'failed' => $n->failed,
                'pending' => $n->pending,
                'platforms' => $n->platforms ?? [],
                'idempotencyKey' => $n->idempotency_key,
            ];
        })->values()->all();

        $subscribers = $subscriberQuery->latest('last_seen_at')->limit(250)->get()->map(function (Subscriber $s) {
            return [
                'id' => $s->external_id,
                'platform' => $s->platform,
                'device' => $s->device ?: 'Unknown device',
                'provider' => $s->provider ?: ucfirst($s->platform),
                'country' => $s->country ?: '—',
                'status' => $s->status,
                'createdAt' => $s->created_at?->toIso8601String(),
                'lastSeenAt' => $s->last_seen_at?->toIso8601String(),
                'notifications' => $s->notifications_count,
                'token' => $s->external_id,
            ];
        })->values()->all();

        $deliveries = $deliveryQuery->with(['notification:id,uuid,title', 'subscriber:id,external_id,platform,provider'])
            ->latest('id')->limit(120)->get()->map(function (Delivery $d) {
                return [
                    'id' => 'dlv_'.$d->id,
                    'notificationId' => $d->notification?->uuid,
                    'notificationTitle' => $d->notification?->title,
                    'subscriberId' => $d->subscriber?->external_id,
                    'platform' => $d->platform,
                    'provider' => $d->provider,
                    'status' => $d->status,
                    'attempts' => $d->attempts,
                    'latency' => $d->accepted_at ? max(42, (int) $d->created_at?->diffInMilliseconds($d->accepted_at)) : null,
                    'error' => $d->error_message,
                    'createdAt' => $d->created_at?->toIso8601String(),
                ];
            })->values()->all();

        $apiKeys = ApiKey::query()->where('project_id', $project->id)->latest('id')->get()->map(function (ApiKey $k) {
            return [
                'id' => 'key_'.$k->id,
                'name' => $k->name,
                'type' => $k->type,
                'env' => $k->environment,
                'prefix' => $k->key_prefix,
                'scopes' => $k->scopes ?? [],
                'createdAt' => $k->created_at?->toIso8601String(),
                'lastUsedAt' => $k->last_used_at?->toIso8601String(),
                'expiresAt' => $k->expires_at?->toIso8601String(),
                'status' => $k->revoked_at ? 'revoked' : ($k->expires_at && $k->expires_at->isPast() ? 'expired' : 'active'),
            ];
        })->values()->all();

        $webhooks = Webhook::query()->where('project_id', $project->id)->latest('id')->get()->map(function (Webhook $w) {
            return [
                'id' => 'whk_'.$w->id,
                'url' => $w->url,
                'description' => $w->description,
                'env' => $w->environment,
                'events' => $w->events ?? [],
                'status' => $w->is_active ? 'active' : 'disabled',
                'secret' => 'whsec_…'.substr($w->secret, -4),
                'successRate' => $w->successRate(),
                'lastDeliveryAt' => $w->last_triggered_at?->toIso8601String(),
                'createdAt' => $w->created_at?->toIso8601String(),
            ];
        })->values()->all();

        $webhookDeliveries = WebhookDelivery::query()
            ->whereHas('webhook', fn ($q) => $q->where('project_id', $project->id))
            ->with('webhook:id,url')
            ->latest('id')->limit(20)->get()
            ->map(function (WebhookDelivery $d) {
                return [
                    'id' => 'evt_'.$d->id,
                    'event' => $d->event,
                    'endpoint' => $d->webhook?->url,
                    'status' => $d->response_code ?: ($d->status === 'failed' ? 500 : 200),
                    'duration' => $d->duration_ms ?: 0,
                    'attempts' => $d->attempts,
                    'createdAt' => $d->created_at?->toIso8601String(),
                ];
            })->values()->all();

        $activity = collect()
            ->merge($notificationQuery->latestFirst()->limit(3)->get()->map(fn (Notification $n) => [
                'type' => 'notification',
                'title' => $n->title.' '.$n->status,
                'meta' => number_format($n->accepted).' accepted · '.number_format($n->failed).' failed',
                'at' => $n->created_at?->toIso8601String(),
                'icon' => 'send',
            ]))
            ->merge($subscriberQuery->latest('id')->limit(2)->get()->map(fn (Subscriber $s) => [
                'type' => 'subscriber',
                'title' => 'New subscriber '.$s->external_id,
                'meta' => ucfirst($s->platform).' · '.$s->provider,
                'at' => $s->created_at?->toIso8601String(),
                'icon' => 'users',
            ]))
            ->merge($webhookDeliveries ? collect($webhookDeliveries)->take(2)->map(fn ($d) => [
                'type' => 'webhook',
                'title' => 'Webhook '.$d['event'],
                'meta' => $d['status'].' · '.$d['endpoint'],
                'at' => $d['createdAt'],
                'icon' => 'webhook',
            ]) : collect())
            ->filter(fn ($a) => $a['at'])
            ->sortByDesc('at')
            ->take(6)
            ->values()
            ->all();

        $monthRows = UsageDaily::query()
            ->where('project_id', $project->id)
            ->whereBetween('date', [now()->startOfMonth()->startOfDay(), now()->endOfDay()])
            ->get();
        $monthAccepted = (int) $monthRows->sum('accepted');
        $monthFailed = (int) $monthRows->sum('failed');
        $monthNotify = (int) $monthRows->sum('notifications_count');

        $platformUsageTotal = max(1, array_sum(array_column($platformSeries, 'value')));
        $platformUsage = array_map(fn ($p) => [
            'platform' => $p['label'],
            'units' => $p['value'],
            'share' => round(($p['value'] / $platformUsageTotal) * 100, 1),
        ], $platformSeries);

        $project->loadMissing('planModel');
        $defaultPlan = Plan::query()->where('is_default', true)->first()
            ?: Plan::query()->orderBy('price')->orderBy('sort')->first();
        $currentPlan = $project->planModel ?: $defaultPlan;
        $activePlans = Plan::query()->active()->get();

        $planPayload = $activePlans->map(function (Plan $plan) use ($project) {
            return [
                'id' => $plan->id,
                'slug' => $plan->slug,
                'name' => $plan->name,
                'description' => $plan->description,
                'currency' => $plan->currency,
                'price' => $plan->price,
                'yearlyPrice' => $plan->priceFor('year'),
                'monthlyLabel' => Money::format($plan->priceFor('month'), $plan->currency),
                'yearlyLabel' => Money::format($plan->priceFor('year'), $plan->currency),
                'dailyLimit' => $plan->daily_limit,
                'features' => $plan->featureList(),
                'isActive' => $plan->is_active,
                'isDefault' => $plan->is_default,
                'isCurrent' => (int) $project->plan_id === (int) $plan->id,
                'isFree' => $plan->isFree(),
            ];
        })->values()->all();

        $gatewayPayload = PaymentGateway::query()
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->map(function (PaymentGateway $gateway) {
                $configured = $gateway->isConfigured();

                return [
                    'code' => $gateway->code,
                    'name' => $gateway->name,
                    'currency' => strtoupper($gateway->currency),
                    'exchangeRate' => (float) $gateway->exchange_rate,
                    'mode' => $gateway->mode,
                    'isEnabled' => (bool) $gateway->is_enabled,
                    'isConfigured' => $configured,
                    'isAvailable' => (bool) $gateway->is_enabled && $configured,
                ];
            })
            ->values()
            ->all();

        $invoicePayload = Invoice::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (Invoice $invoice) => [
                'uuid' => $invoice->uuid,
                'number' => $invoice->number,
                'status' => $invoice->status,
                'total' => Money::format($invoice->total, $invoice->currency),
                'currency' => $invoice->currency,
                'issuedAt' => $invoice->issued_at?->toIso8601String(),
                'issuedLabel' => $invoice->issued_at?->format('M j, Y'),
                'url' => route('dashboard.billing.invoice', $invoice),
            ])
            ->values()
            ->all();

        $paymentPayload = Payment::query()
            ->where('user_id', $user->id)
            ->with('gateway:id,name,code')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(function (Payment $payment) {
                $resumeUrl = $payment->metadata['checkout_url'] ?? null;
                if (! is_string($resumeUrl) || ! preg_match('~^https?://~i', $resumeUrl)) {
                    $resumeUrl = null;
                }

                return [
                    'reference' => $payment->reference,
                    'status' => $payment->status,
                    'statusLabel' => $payment->statusLabel(),
                    'statusTone' => $payment->statusTone(),
                    'amount' => Money::format($payment->amount, $payment->currency),
                    'currency' => $payment->currency,
                    'gateway' => $payment->gateway?->name ?? ucfirst($payment->gateway_code),
                    'planName' => $payment->plan_name,
                    'cycle' => $payment->billing_cycle,
                    'createdAt' => $payment->created_at?->toIso8601String(),
                    'createdLabel' => $payment->created_at?->format('M j, Y'),
                    'paidAt' => $payment->paid_at?->toIso8601String(),
                    'resumeUrl' => $payment->status === 'pending' ? $resumeUrl : null,
                ];
            })
            ->values()
            ->all();

        $planInfo = [
            'id' => $currentPlan?->id,
            'name' => $project->plan ?: ($currentPlan?->name ?? 'Free'),
            'description' => $currentPlan?->description ?: 'Free forever',
            'currency' => $currentPlan?->currency ?? 'USD',
            'monthlyLabel' => $currentPlan ? Money::format($currentPlan->priceFor('month'), $currentPlan->currency) : '$0',
            'yearlyLabel' => $currentPlan ? Money::format($currentPlan->priceFor('year'), $currentPlan->currency) : '$0',
            'dailyLimit' => $dailyLimit,
            'features' => $currentPlan?->featureList() ?? [],
            'expiresAt' => $project->plan_expires_at?->toIso8601String(),
            'expiresLabel' => $project->plan_expires_at?->format('M j, Y'),
            'subscriptionStatus' => $project->subscription_status,
            'isFree' => $currentPlan?->isFree() ?? true,
        ];

        return [
            'user' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'Owner',
                'initials' => $user->initials,
            ],
            'projects' => $projectPayload,
            'activeProject' => 'prj_'.$project->id,
            'activeProjectDbId' => $project->id,
            'kpis' => [
                'subscribers' => $activeSubscribers,
                'subscribersChange' => $subscribersChange,
                'notifications' => $notificationsCount,
                'notificationsChange' => 0,
                'accepted' => $accepted,
                'failed' => $failed,
                'successRate' => $successRate,
                'successRateChange' => 0,
                'quotaUsed' => $quotaUsed,
                'quotaLimit' => $dailyLimit,
            ],
            'deliveriesSeries' => $deliveriesSeries,
            'growthSeries' => $growthSeries,
            'platformSeries' => $platformSeries,
            'notifications' => $notifications,
            'subscribers' => $subscribers,
            'deliveries' => $deliveries,
            'apiKeys' => $apiKeys,
            'webhooks' => $webhooks,
            'webhookDeliveries' => $webhookDeliveries,
            'activity' => $activity,
            'usage' => [
                'today' => [
                    'used' => $quotaUsed,
                    'limit' => $dailyLimit,
                    'warningAt' => (int) round($dailyLimit * 0.8),
                    'accepted' => (int) ($todayUsage->accepted ?? 0),
                    'failed' => (int) ($todayUsage->failed ?? 0),
                ],
                'month' => [
                    'delivered' => $monthAccepted,
                    'failed' => $monthFailed,
                    'total' => $monthAccepted + $monthFailed,
                    'notifications' => $monthNotify,
                    'avgDaily' => $monthRows->count() ? (int) round(($monthAccepted + $monthFailed) / $monthRows->count()) : 0,
                ],
                'yesterday' => ['used' => (int) ($yesterdayUsage->units ?? 0), 'limit' => $dailyLimit],
                'platformUsage' => $platformUsage,
                'history' => array_map(fn ($row) => [
                    'date' => $row['date'],
                    'label' => $row['label'],
                    'units' => $row['total'],
                    'limit' => $dailyLimit,
                ], $deliveriesSeries),
                'plan' => $planInfo,
                'plans' => $planPayload,
                'gateways' => $gatewayPayload,
                'invoices' => $invoicePayload,
                'payments' => $paymentPayload,
                'checkoutUrl' => route('dashboard.billing.checkout'),
            ],
        ];
    }
}
