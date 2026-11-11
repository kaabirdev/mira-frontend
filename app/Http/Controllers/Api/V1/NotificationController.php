<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\Subscriber;
use App\Models\UsageDaily;
use App\Support\NotificationDispatcher;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    public function store(Request $request, NotificationDispatcher $dispatcher)
    {
        $project = $request->attributes->get('project');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:3000'],
            'url' => ['nullable', 'url', 'max:2048'],
            'platforms' => ['required', 'array', 'min:1'],
            'platforms.*' => [Rule::in(['web', 'android', 'ios'])],
            'target' => ['nullable', 'array'],
            'target.type' => ['nullable', Rule::in(['all', 'segment', 'individual'])],
            'target.value' => ['nullable', 'string', 'max:120'],
            'audience' => ['nullable', 'string', 'max:160'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        if (! empty($data['idempotency_key'])) {
            $existing = Notification::query()
                ->where('project_id', $project->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existing) {
                return response()->json(['data' => $this->present($existing), 'duplicate' => true], 200);
            }
        }

        try {
            $result = $dispatcher->send($project, [
                'title' => $data['title'],
                'body' => $data['body'],
                'url' => $data['url'] ?? null,
                'platforms' => $data['platforms'],
                'target_type' => $data['target']['type'] ?? 'all',
                'target_value' => $data['target']['value'] ?? null,
                'audience' => $data['audience'] ?? 'All subscribers',
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => $this->present($result['notification']),
            'units_reserved' => $result['units'],
        ], 202);
    }

    public function show(Request $request, string $uuid)
    {
        $project = $request->attributes->get('project');
        $notification = Notification::query()
            ->where('project_id', $project->id)
            ->where('uuid', $uuid)
            ->firstOrFail();

        return response()->json(['data' => $this->present($notification)]);
    }

    protected function present(Notification $notification): array
    {
        return [
            'id' => $notification->uuid,
            'title' => $notification->title,
            'body' => $notification->body,
            'url' => $notification->url,
            'status' => $notification->status,
            'audience' => $notification->audience,
            'platforms' => $notification->platforms,
            'total' => $notification->total,
            'accepted' => $notification->accepted,
            'failed' => $notification->failed,
            'pending' => $notification->pending,
            'created_at' => $notification->created_at?->toIso8601String(),
            'completed_at' => $notification->completed_at?->toIso8601String(),
        ];
    }
}
