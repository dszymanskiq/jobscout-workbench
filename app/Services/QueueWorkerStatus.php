<?php

namespace App\Services;

use App\Enums\CodingAgent;
use Illuminate\Support\Facades\Cache;

class QueueWorkerStatus
{
    private const KEY = 'jobscout:queue-worker';

    private array $agentStatuses = [];

    private int $checkAgentsAt = 0;

    private int $heartbeatAt = 0;

    public function refresh(CodingAgentRunner $runner, ?int $jobTimeout = null): void
    {
        $now = now()->getTimestamp();
        if ($jobTimeout === null && $now < $this->heartbeatAt) {
            return;
        }

        if ($now >= $this->checkAgentsAt) {
            $this->agentStatuses = [];
            foreach (CodingAgent::cases() as $agent) {
                $this->agentStatuses[$agent->value] = $runner->availability($agent);
            }
            $this->checkAgentsAt = $now + 30;
        }

        // A worker cannot publish another heartbeat while it is handling a job.
        $this->publish($this->agentStatuses, ($jobTimeout ?? 0) + 20);
        $this->heartbeatAt = $now + 5;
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
            in_array($agents[$agent->value] ?? null, ['available', 'installed'], true) => null,
            ($agents[$agent->value] ?? null) === 'sign_in_required' => "Sign in to {$agent->name} on the queue worker and try again.",
            ($agents[$agent->value] ?? null) === 'check_failed' => "Could not check {$agent->name} on the queue worker. Check its configuration and try again.",
            default => "Install {$agent->name} on the queue worker or choose another agent in Settings.",
        };
    }

    private function process(): string
    {
        return gethostname().':'.getmypid();
    }
}
