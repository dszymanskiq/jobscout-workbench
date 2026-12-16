<?php

namespace App\Providers;

use App\Services\CodingAgentRunner;
use App\Services\QueueWorkerStatus;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(QueueWorkerStatus::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(QueueWorkerStatus $status, CodingAgentRunner $runner): void
    {
        Queue::looping(function (Looping $event) use ($status, $runner): void {
            if ($event->connectionName === 'job-searches' && in_array('job-searches', explode(',', $event->queue), true)) {
                $status->refresh($runner);
            }
        });

        Queue::before(function (JobProcessing $event) use ($status, $runner): void {
            if ($event->connectionName === 'job-searches' && $event->job->getQueue() === 'job-searches') {
                $status->refresh($runner, $event->job->timeout() ?? 300);
            }
        });

        Event::listen(function (WorkerStopping $event) use ($status): void {
            if ($event->connectionName === 'job-searches' && in_array('job-searches', explode(',', $event->queue ?? ''), true)) {
                $status->stop();
            }
        });
    }
}
