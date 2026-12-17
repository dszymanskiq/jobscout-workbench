<?php

namespace App\Jobs;

use App\Enums\CodingAgent;
use App\Services\CodingAgentModelCatalog;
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

    public function handle(CodingAgentModelCatalog $catalog): void
    {
        $catalog->refresh($this->agent);
    }

    public function failed(): void
    {
        app(CodingAgentModelCatalog::class)->failed($this->agent);
    }
}
