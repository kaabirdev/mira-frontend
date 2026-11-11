<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UsageDaily;
use Illuminate\Http\Request;

class UsageController extends Controller
{
    public function show(Request $request)
    {
        $project = $request->attributes->get('project');
        $today = UsageDaily::query()
            ->where('project_id', $project->id)
            ->where('date', now()->startOfDay())
            ->first();

        $limit = $project->daily_limit ?: config('mira.daily_free_units', 1000);
        $used = (int) ($today->units ?? 0);

        return response()->json([
            'data' => [
                'date' => now()->toDateString(),
                'used' => $used,
                'limit' => $limit,
                'remaining' => max(0, $limit - $used),
                'accepted' => (int) ($today->accepted ?? 0),
                'failed' => (int) ($today->failed ?? 0),
                'plan' => $project->plan,
            ],
        ]);
    }
}
