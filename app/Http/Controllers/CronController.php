<?php

namespace App\Http\Controllers;

use App\Support\CronRunner;
use Illuminate\Http\Request;

class CronController extends Controller
{
    /**
     * Shared-hosting web cron endpoint. Call it from cPanel, Plesk or any
     * external scheduler that can reach the public site.
     */
    public function run(Request $request, string $token)
    {
        $expected = (string) mira_setting('cron.token', '');

        if ($expected === '' || ! hash_equals($expected, $token)) {
            abort(404);
        }

        $task = (string) $request->query('task', 'all');

        if ($task !== 'all' && ! array_key_exists($task, CronRunner::TASKS)) {
            return response()->json([
                'ok' => false,
                'error' => 'Unknown task.',
                'available' => array_merge(['all'], array_keys(CronRunner::TASKS)),
            ], 422);
        }

        $runs = $task === 'all' ? CronRunner::runAll() : [CronRunner::run($task)];

        return response()->json([
            'ok' => collect($runs)->every(fn ($run) => $run->status === 'success'),
            'ran_at' => now()->toIso8601String(),
            'tasks' => collect($runs)->map(fn ($run) => [
                'task' => $run->task,
                'status' => $run->status,
                'duration_ms' => $run->duration_ms,
                'output' => $run->output,
            ])->all(),
        ]);
    }
}
