<?php

namespace App\Jobs;

use App\Models\JobSearchRun;
use App\Services\JobSearch\JobSearch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunJobSearch implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public bool $failOnTimeout = true;

    public function __construct(public int $runId)
    {
        $this->onConnection('job-searches');
    }

    public function handle(JobSearch $search): void
    {
        $run = JobSearchRun::query()->findOrFail($this->runId);
        $claimed = JobSearchRun::query()->whereKey($run->id)->where('status', 'queued')
            ->update(['status' => 'running', 'started_at' => now()]);

        if ($claimed) {
            $search->run($run->refresh());
        }
    }

    public function failed(?\Throwable $exception): void
    {
        JobSearchRun::query()->whereKey($this->runId)->active()->update([
            'status' => 'failed',
            'finish_reason' => 'worker_failure',
            'finished_at' => now(),
        ]);
    }
}
