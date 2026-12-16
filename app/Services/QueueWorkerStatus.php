<?php

namespace App\Services;

use App\Enums\CodingAgent;
use Illuminate\Support\Facades\Cache;

class QueueWorkerStatus
{
    private const KEY = 'jobscout:queue-worker';

    private array $installedAgents = [];

    private int $heartbeatAt = 0;

    public function refresh(CodingAgentRunner $runner, ?int $jobTimeout = null): void
    {
        $now = now()->getTimestamp();
        if ($jobTimeout === null && $now < $this->heartbeatAt) {
            return;
        }

        if ($now >= $this->heartbeatAt) {
            foreach (CodingAgent::cases() as $agent) {
                $this->installedAgents[$agent->value] = $runner->executable($agent) !== null;
            }
            $this->heartbeatAt = $now + 5;
        }

        // A worker cannot publish another heartbeat while it is handling a job.
        $this->publish($this->installedAgents, ($jobTimeout ?? 0) + 20);
    }

    public function publish(array $agents, int $seconds = 20): void
    {
        Cache::store('database')->put(self::KEY, [
            'process' => $this->process(),
            'agents' => $agents,
        ], $seconds);
    }

    public function stop(): void
    {
        $cache = Cache::store('database');
        if (($cache->get(self::KEY)['process'] ?? null) === $this->process()) {
            $cache->forget(self::KEY);
        }
    }

    public function agents(): ?array
    {
        return Cache::store('database')->get(self::KEY)['agents'] ?? null;
    }

    public function online(): bool
    {
        return $this->agents() !== null;
    }

    public function errorFor(CodingAgent $agent): ?string
    {
        $agents = $this->agents();

        return match (true) {
            $agents === null => 'Queue worker unavailable. Start the JobScout worker and try again.',
            ($agents[$agent->value] ?? false) === true => null,
            default => "Install {$agent->name} on the queue worker or choose another agent in Settings.",
        };
    }

    private function process(): string
    {
        return gethostname().':'.getmypid();
    }
}
