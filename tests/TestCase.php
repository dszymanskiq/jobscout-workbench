<?php

namespace Tests;

use App\Enums\CodingAgent;
use App\Services\QueueWorkerStatus;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function fakeQueueWorker(CodingAgent ...$agents): void
    {
        app(QueueWorkerStatus::class)->publish(array_fill_keys(
            array_map(fn (CodingAgent $agent) => $agent->value, $agents),
            'available',
        ));
    }
}
