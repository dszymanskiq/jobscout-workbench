<?php

namespace App\Jobs;

use App\Enums\CodingAgent;
use App\Services\CodingAgentModels;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshCodingAgentModels implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 40;

    public bool $failOnTimeout = true;

    public function __construct(public CodingAgent $agent)
    {
        $this->onConnection('job-searches');
    }

    public function handle(CodingAgentModels $models): void
    {
        $models->refresh($this->agent);
    }

    public function failed(): void
    {
        app(CodingAgentModels::class)->failed($this->agent);
    }
}
