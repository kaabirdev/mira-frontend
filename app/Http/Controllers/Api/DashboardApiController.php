<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\Notification;
use App\Models\Project;
use App\Models\Subscriber;
use App\Models\Webhook;
use App\Support\DashboardData;
use App\Support\NotificationDispatcher;
use App\Support\Token;
use App\Support\WebhookDispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DashboardApiController extends Controller
{
    public function data(Request $request)
    {
        $activeProjectId = (int) $request->cookie('mira_project');

        return response()->json(DashboardData::for($request->user(), $activeProjectId ?: null));
    }

    public function storeProject(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'env' => ['required', Rule::in(['live', 'test'])],
        ]);

        $base = Str::slug($data['name']) ?: 'project';
        $slug = $base;
        $i = 2;
        while ($request->user()->projects()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        $project = Project::query()->create([
            'user_id' => $request->user()->id,
            'name' => $data['name'],
            'slug' => $slug,
            'environment' => $data['env'],
            'plan' => 'Free',
            'daily_limit' => config('mira.daily_free_units', 1000),
        ]);

        return response()->json(['ok' => true, 'project' => $project]);
    }

    public function selectProject(Request $request, Project $project)
    {
        abort_unless($project->user_id === $request->user()->id, 403);

        return response()
            ->json(['ok' => true, 'project' => $project->id])
            ->withCookie(cookie('mira_project', (string) $project->id, 60 * 24 * 365));
    }

    public function storeSubscriber(Request $request)
    {
        $project = $this->activeProject($request);

        $data = $request->validate([
            'external_id' => ['nullable', 'string', 'max:80'],
            'platform' => ['required', Rule::in(['web', 'android', 'ios'])],
            'device' => ['nullable', 'string', 'max:160'],
            'status' => ['required', Rule::in(['active', 'expired', 'unsubscribed', 'pending'])],
            'token' => ['nullable', 'string', 'max:2000'],
        ]);

        $external = $data['external_id'] ?: 'sub_'.Str::upper(Str::random(12));

        $subscriber = Subscriber::query()->updateOrCreate(
            ['project_id' => $project->id, 'external_id' => $external],
            [
                'platform' => $data['platform'],
                'device' => $data['device'] ?? 'Unknown device',
                'provider' => match ($data['platform']) {
                    'android' => 'FCM',
                    'ios' => 'APNs',
                    default => 'Web Push',
                },
                'endpoint' => $data['token'] ?? null,
                'status' => $data['status'],
                'country' => '—',
                'subscribed_at' => now(),
                'last_seen_at' => now(),
                'source' => 'dashboard',
            ]
        );

        return response()->json(['ok' => true, 'subscriber' => $subscriber]);
    }

    public function destroySubscriber(Request $request, string $subscriber)
    {
        $ids = $request->user()->projects()->pluck('id');
        $record = Subscriber::query()
            ->whereIn('project_id', $ids)
            ->where('external_id', $subscriber)
            ->firstOrFail();

        $record->delete();

        return response()->json(['ok' => true]);
    }

    public function storeNotification(Request $request, NotificationDispatcher $dispatcher)
    {
        $project = $this->activeProject($request);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:3000'],
            'url' => ['nullable', 'url', 'max:2048'],
            'platforms' => ['required', 'array', 'min:1'],
            'platforms.*' => [Rule::in(['web', 'android', 'ios'])],
            'target_type' => ['required', Rule::in(['all', 'segment', 'individual'])],
            'target_value' => ['nullable', 'string', 'max:120'],
            'audience' => ['nullable', 'string', 'max:160'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        if (! empty($data['idempotency_key'])) {
            $existing = Notification::query()
                ->where('project_id', $project->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existing) {
                return response()->json(['ok' => true, 'notification' => $existing, 'duplicate' => true]);
            }
        }

        try {
            $result = $dispatcher->send($project, $data, $request->user()->id);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'notification' => $result['notification'],
            'units' => $result['units'],
        ], 201);
    }

    public function showNotification(Request $request, string $uuid)
    {
        $ids = $request->user()->projects()->pluck('id');
        $notification = Notification::query()->whereIn('project_id', $ids)->where('uuid', $uuid)->firstOrFail();

        return response()->json(['notification' => $notification]);
    }

    public function storeKey(Request $request)
    {
        $project = $this->activeProject($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(['secret', 'publishable'])],
            'env' => ['required', Rule::in(['live', 'test'])],
            'scopes' => ['array'],
            'scopes.*' => ['string', 'max:60'],
            'expiry' => ['nullable', Rule::in(['never', '7', '30', '90', '365'])],
        ]);

        $scopes = $data['type'] === 'publishable' ? ['subscribers:write'] : ($data['scopes'] ?? []);
        if ($data['type'] === 'secret' && empty($scopes)) {
            return response()->json(['message' => 'Select at least one scope.'], 422);
        }

        $expiry = $data['expiry'] ?? 'never';
        [$key, $plain] = Token::issue(
            $project,
            $data['name'],
            $data['type'],
            $data['env'],
            $scopes,
            $request->user()->id,
            $expiry === 'never' ? null : (int) $expiry
        );

        return response()->json(['ok' => true, 'key' => $key, 'secret' => $plain], 201);
    }

    public function revokeKey(Request $request, ApiKey $apiKey)
    {
        abort_unless($request->user()->projects()->whereKey($apiKey->project_id)->exists(), 403);
        $apiKey->forceFill(['revoked_at' => now()])->save();

        return response()->json(['ok' => true]);
    }

    public function storeWebhook(Request $request)
    {
        $project = $this->activeProject($request);

        $data = $request->validate([
            'url' => ['required', 'url', 'max:2048'],
            'description' => ['nullable', 'string', 'max:160'],
            'env' => ['required', Rule::in(['live', 'test'])],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', 'max:80'],
        ]);

        $webhook = Webhook::query()->create([
            'project_id' => $project->id,
            'url' => $data['url'],
            'description' => $data['description'] ?? 'Webhook endpoint',
            'environment' => $data['env'],
            'events' => $data['events'],
            'secret' => Token::webhookSecret(),
            'is_active' => true,
        ]);

        return response()->json(['ok' => true, 'webhook' => $webhook, 'secret' => $webhook->secret], 201);
    }

    public function toggleWebhook(Request $request, Webhook $webhook)
    {
        abort_unless($request->user()->projects()->whereKey($webhook->project_id)->exists(), 403);
        $webhook->update(['is_active' => ! $webhook->is_active]);

        return response()->json(['ok' => true, 'is_active' => $webhook->is_active]);
    }

    public function destroyWebhook(Request $request, Webhook $webhook)
    {
        abort_unless($request->user()->projects()->whereKey($webhook->project_id)->exists(), 403);
        $webhook->delete();

        return response()->json(['ok' => true]);
    }

    public function testWebhook(Request $request, Webhook $webhook, WebhookDispatcher $dispatcher)
    {
        abort_unless($request->user()->projects()->whereKey($webhook->project_id)->exists(), 403);
        $delivery = $dispatcher->test($webhook);

        return response()->json([
            'ok' => true,
            'status' => $delivery->response_code,
            'delivery' => $delivery,
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $user->update($data);

        return response()->json(['ok' => true, 'user' => $user]);
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (! Hash::check($data['current_password'], $request->user()->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }

        $request->user()->update(['password' => $data['password']]);
        $request->session()->regenerate();

        return response()->json(['ok' => true]);
    }

    protected function activeProject(Request $request): Project
    {
        $id = (int) $request->cookie('mira_project');
        $project = $id ? $request->user()->projects()->find($id) : null;

        return $project ?: $request->user()->projects()->firstOrFail();
    }

    protected function authorizeSubscriber(Request $request, Subscriber $subscriber): void
    {
        abort_unless(
            $request->user()->projects()->whereKey($subscriber->project_id)->exists(),
            403
        );
    }
}
