<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Subscriber;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubscriberController extends Controller
{
    public function index(Request $request)
    {
        $project = $request->attributes->get('project');

        $subscribers = Subscriber::query()
            ->where('project_id', $project->id)
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->latest('id')
            ->paginate(min(100, (int) $request->query('per_page', 25)));

        return response()->json($subscribers);
    }

    public function store(Request $request)
    {
        $project = $request->attributes->get('project');

        $data = $request->validate([
            'external_id' => ['nullable', 'string', 'max:80'],
            'platform' => ['required', Rule::in(['web', 'android', 'ios'])],
            'token' => ['nullable', 'string', 'max:2000'],
            'endpoint' => ['nullable', 'string', 'max:2000'],
            'email' => ['nullable', 'email', 'max:190'],
            'locale' => ['nullable', 'string', 'max:20'],
            'device' => ['nullable', 'string', 'max:160'],
            'tags' => ['nullable', 'array'],
        ]);

        $external = $data['external_id'] ?? 'sub_'.strtoupper(bin2hex(random_bytes(8)));

        $subscriber = Subscriber::query()->updateOrCreate(
            ['project_id' => $project->id, 'external_id' => $external],
            [
                'platform' => $data['platform'],
                'device' => $data['device'] ?? null,
                'provider' => match ($data['platform']) {
                    'android' => 'FCM',
                    'ios' => 'APNs',
                    default => 'Web Push',
                },
                'endpoint' => $data['endpoint'] ?? $data['token'] ?? null,
                'email' => $data['email'] ?? null,
                'locale' => $data['locale'] ?? 'en',
                'tags' => $data['tags'] ?? null,
                'status' => 'active',
                'subscribed_at' => now(),
                'last_seen_at' => now(),
                'source' => 'api',
            ]
        );

        return response()->json(['data' => $subscriber], 201);
    }

    public function destroy(Request $request, string $externalId)
    {
        $project = $request->attributes->get('project');

        $subscriber = Subscriber::query()
            ->where('project_id', $project->id)
            ->where('external_id', $externalId)
            ->firstOrFail();

        $subscriber->update(['status' => 'unsubscribed', 'unsubscribed_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
