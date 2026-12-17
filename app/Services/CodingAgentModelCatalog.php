<?php

namespace App\Services;

use App\Enums\CodingAgent;
use App\Jobs\RefreshCodingAgentModels;
use Closure;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\RuntimeException as ProcessRuntimeException;
use Symfony\Component\Process\InputStream;
use Throwable;

class CodingAgentModelCatalog
{
    private const RPC_CLIENT = ['name' => 'jobscout', 'title' => 'JobScout Workbench', 'version' => '1.0.0'];

    public function __construct(private CodingAgentRunner $runner) {}

    public function state(CodingAgent $agent): array
    {
        $key = $this->key($agent);
        $pending = $key.':pending';
        $entries = Cache::store('database')->many([$key, $pending]);

        return [
            'models' => $entries[$key]['models'] ?? [],
            'error' => $entries[$key]['error'] ?? null,
            'refreshing' => $entries[$pending] !== null,
        ];
    }

    public function queueRefresh(CodingAgent $agent): void
    {
        $cache = Cache::store('database');
        $pending = $this->key($agent).':pending';

        if (! $cache->add($pending, true, now()->addMinutes(10))) {
            return;
        }

        try {
            RefreshCodingAgentModels::dispatch($agent);
        } catch (Throwable $exception) {
            $cache->forget($pending);
            throw $exception;
        }
    }

    public function refresh(CodingAgent $agent): void
    {
        try {
            $models = $this->discover($agent);
        } catch (CodingAgentException|ProcessRuntimeException|ProcessTimedOutException) {
            $this->failed($agent);

            return;
        }

        $this->save($agent, $models, $models === [] ? "{$agent->name} reported no selectable models." : null);
    }

    public function failed(CodingAgent $agent): void
    {
        $this->save($agent, $this->state($agent)['models'], "Could not load models from {$agent->name}. Check the worker’s agent login and CLI version.");
    }

    private function save(CodingAgent $agent, array $models, ?string $error): void
    {
        $cache = Cache::store('database');
        $key = $this->key($agent);
        $cache->put($key, ['models' => $models, 'error' => $error], now()->addDay());
        $cache->forget($key.':pending');
    }

    private function key(CodingAgent $agent): string
    {
        return 'jobscout:models:'.$agent->value;
    }

    private function discover(CodingAgent $agent): array
    {
        $executable = $this->runner->executable($agent) ?? throw new CodingAgentException('Agent executable unavailable.');
        $directory = sys_get_temp_dir().'/jobscout-models-'.Str::random(24);
        File::makeDirectory($directory, 0700);

        try {
            $rows = match ($agent) {
                CodingAgent::Codex => $this->codexModels($executable, $directory),
                CodingAgent::Hermes => $this->hermesModels($executable, $directory),
                CodingAgent::OpenCode => $this->openCodeModels($executable, $directory),
            };
        } finally {
            File::deleteDirectory($directory);
        }

        $models = [];
        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            if (is_string($id) && preg_match('~\A[a-zA-Z0-9][a-zA-Z0-9._:/@+-]{0,254}\z~', $id)) {
                $label = is_string($row['label'] ?? null) ? Str::limit(Str::squish($row['label']), 150, '') : '';
                $models[$id] = ['id' => $id, 'label' => $label === '' ? $id : $label];
            }
        }

        return array_values($models);
    }

    private function openCodeModels(string $executable, string $directory): array
    {
        $process = Process::path($directory)->timeout(30)
            ->env(['OPENCODE_DISABLE_PROJECT_CONFIG' => '1'] + $this->runner->isolatedEnvironment())
            ->run([$executable, 'models']);

        if ($process->failed()) {
            throw new CodingAgentException('OpenCode did not return its model list.');
        }

        $ids = array_filter(explode("\n", $process->output()), fn (string $line) => str_contains($line, '/'));

        return array_map(fn (string $id) => ['id' => trim($id)], $ids);
    }

    private function codexModels(string $executable, string $directory): array
    {
        return $this->withRpcProcess([$executable, 'app-server'], $directory, function (InvokedProcess $process, InputStream $input): array {
            $this->request($process, $input, 1, 'initialize', ['clientInfo' => self::RPC_CLIENT]);
            $input->write("{\"jsonrpc\":\"2.0\",\"method\":\"initialized\"}\n");

            $models = [];
            $cursor = null;
            $id = 2;
            do {
                $page = $this->request($process, $input, $id++, 'model/list', ['limit' => 100, 'cursor' => $cursor]);
                foreach ($page['data'] ?? [] as $row) {
                    $models[] = ['id' => $row['model'] ?? null, 'label' => $row['displayName'] ?? null];
                }
                $cursor = $page['nextCursor'] ?? null;
            } while (is_string($cursor) && $cursor !== '');

            return $models;
        });
    }

    private function hermesModels(string $executable, string $directory): array
    {
        return $this->withRpcProcess([$executable, 'acp'], $directory, function (InvokedProcess $process, InputStream $input) use ($directory): array {
            $this->request($process, $input, 1, 'initialize', [
                'protocolVersion' => 1,
                'clientCapabilities' => new \stdClass,
                'clientInfo' => self::RPC_CLIENT,
            ]);

            $session = $this->request($process, $input, 2, 'session/new', ['cwd' => $directory, 'mcpServers' => []]);
            $rows = $session['models']['availableModels'] ?? throw new CodingAgentException('Hermes did not report its ACP models.');

            return array_map(fn (array $row) => ['id' => $row['modelId'] ?? null, 'label' => $row['name'] ?? null], $rows);
        });
    }

    private function withRpcProcess(array $command, string $directory, Closure $read): array
    {
        $input = new InputStream;
        $process = Process::path($directory)->timeout(30)->env($this->runner->isolatedEnvironment())
            ->input($input)->start($command);

        try {
            return $read($process, $input);
        } finally {
            $input->close();
            $process->stop(0);
        }
    }

    private function request(InvokedProcess $process, InputStream $input, int $id, string $method, array $params): array
    {
        $input->write(json_encode(['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params], JSON_THROW_ON_ERROR)."\n");
        $buffer = '';
        $result = null;
        $process->waitUntil(function (string $type, string $chunk) use (&$buffer, &$result, $id): bool {
            if ($type !== 'out') {
                return false;
            }

            $lines = explode("\n", $buffer.$chunk);
            $buffer = array_pop($lines);
            foreach ($lines as $line) {
                $response = json_decode($line, true);
                if (($response['id'] ?? null) === $id) {
                    $result = $response['result'] ?? false;

                    return true;
                }
            }

            return false;
        });

        return is_array($result) ? $result : throw new CodingAgentException('The model catalog request failed.');
    }
}
