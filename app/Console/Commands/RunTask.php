<?php

namespace App\Console\Commands;

use App\Support\CronRunner;
use Illuminate\Console\Command;

class RunTask extends Command
{
    protected $signature = 'mira:run-task {task=all : maintenance, backup, billing, cache or all}';

    protected $description = 'Run Mira maintenance tasks (used by the scheduler and web cron)';

    public function handle(): int
    {
        $task = (string) $this->argument('task');

        if ($task === 'all') {
            $runs = CronRunner::runAll();
        } else {
            if (! array_key_exists($task, CronRunner::TASKS)) {
                $this->error('Unknown task "'.$task.'". Available: '.implode(', ', array_keys(CronRunner::TASKS)).', all');

                return self::FAILURE;
            }

            $runs = [CronRunner::run($task)];
        }

        $failed = false;

        foreach ($runs as $run) {
            $line = strtoupper($run->status).'  '.$run->task.' ('.$run->duration_ms.' ms)';

            if ($run->status === 'success') {
                $this->info($line);
                $this->line('  '.$run->output);
            } else {
                $failed = true;
                $this->error($line);
                $this->line('  '.$run->output);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
