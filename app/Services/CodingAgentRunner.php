<?php

namespace App\Services;

use App\Enums\CodingAgent;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\RuntimeException as ProcessRuntimeException;
use Symfony\Component\Process\ExecutableFinder;

class CodingAgentRunner
{
    public function executable(CodingAgent $agent): ?string
    {
        $path = config('search.executables.'.$agent->value) ?: (new ExecutableFinder)->find($agent->value);

        return $path && is_file($path) && is_executable($path) ? $path : null;
    }

    public function run(CodingAgent $agent, string $prompt, float $deadline, bool $browse, ?string $model = null, ?string $searchToolsUrl = null): array
    {
        $executable = $this->executable($agent)
            ?? throw new CodingAgentException("{$agent->name} is unavailable on the worker.");

        $directory = sys_get_temp_dir().'/jobscout-agent-'.Str::random(24);
        $resultPath = $directory.'/result.json';
        File::makeDirectory($directory, 0700);

        try {
            $modelOption = $model === null ? [] : ['--model', $model];
            $arguments = match ($agent) {
                CodingAgent::Codex => [
                    ...($browse ? ['exec', '--dangerously-bypass-approvals-and-sandbox'] : ['--ask-for-approval', 'never', 'exec', '--sandbox', 'read-only']),
                    '--skip-git-repo-check', '--ephemeral', '--ignore-rules',
                    '--disable', 'shell_tool', '--disable', 'unified_exec',
                    '--disable', 'apps', '--disable', 'plugins', '--disable', 'multi_agent',
                    '-c', 'skills.config=[]',
                    ...($browse ? $this->codexSearchOptions($searchToolsUrl) : ['-c', 'web_search="disabled"', '-c', 'mcp_servers={}']),
                    '--output-last-message', $resultPath, ...$modelOption, '-',
                ],
                CodingAgent::Hermes => [
                    'chat', '--ignore-rules', '--toolsets', $browse ? 'browser' : 'todo',
                    ...$modelOption, '--quiet', '--oneshot', '--query-file', '-',
                ],
                CodingAgent::OpenCode => ['run', '--auto', '--dir', $directory, '--format', 'json', ...$modelOption],
            };

            $seconds = (int) ceil($deadline - microtime(true));
            if ($seconds < 1) {
                throw new CodingAgentException('The task time budget was reached.');
            }

            $environment = $this->isolatedEnvironment();
            if ($agent === CodingAgent::OpenCode) {
                $environment = [
                    'OPENCODE_CONFIG_CONTENT' => json_encode([
                        'permission' => $browse ? ['*' => 'deny', 'webfetch' => 'allow'] : ['*' => 'deny'],
                        'share' => 'disabled',
                    ], JSON_THROW_ON_ERROR),
                    'OPENCODE_DISABLE_PROJECT_CONFIG' => '1',
                ] + $environment;
            }

            try {
                $process = Process::path($directory)
                    ->env($environment)
                    ->input($prompt)
                    ->timeout($seconds)
                    ->run([$executable, ...$arguments]);
            } catch (ProcessTimedOutException $exception) {
                throw new CodingAgentException("{$agent->name} exceeded the time budget.", previous: $exception);
            } catch (ProcessRuntimeException $exception) {
                throw new CodingAgentException("{$agent->name} could not start on the worker.", previous: $exception);
            }

            if ($process->failed()) {
                if ($agent === CodingAgent::Codex && Str::contains(
                    $process->errorOutput(), ['not logged in', 'not signed in', '401 Unauthorized'], ignoreCase: true,
                )) {
                    throw new CodingAgentException('Sign in to Codex on the queue worker and try again.');
                }

                throw new CodingAgentException("{$agent->name} could not complete its task. Check the worker’s agent login and configuration.");
            }

            $output = match ($agent) {
                CodingAgent::Codex => is_file($resultPath) ? File::get($resultPath) : '',
                CodingAgent::Hermes => $process->output(),
                CodingAgent::OpenCode => $this->openCodeText($process->output()),
            };
            $output = preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/i', '', trim($output));
            $result = json_decode($output, true, 32);

            return is_array($result) ? $result : [];
        } finally {
            File::deleteDirectory($directory);
        }
    }

    private function codexSearchOptions(?string $searchToolsUrl): array
    {
        $browser = $this->codexBrowserServer();
        $servers = array_filter([
            $browser,
            $searchToolsUrl === null ? null : 'jobscout={url='.json_encode($searchToolsUrl, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).',enabled_tools=["check_job_duplicates","save_job_offers","report_job_source_progress","read_public_job_page"]}',
        ]);

        return [
            '-c', $browser === null ? 'web_search="live"' : 'web_search="disabled"',
            '-c', 'mcp_servers={'.implode(',', $servers).'}',
        ];
    }

    private function codexBrowserServer(): ?string
    {
        $browser = config('search.browser_executable') ?: (new ExecutableFinder)->find('playwright-mcp');
        if (! $browser) {
            return null;
        }

        $command = json_encode($browser, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $endpoint = config('search.browser_cdp_endpoint');
        $args = json_encode([
            ...($endpoint ? ['--cdp-endpoint', $endpoint] : ['--headless']),
            '--isolated', '--no-webmcp', '--image-responses', 'omit',
            '--init-page', resource_path('playwright/search-tab-limit.cjs'),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $tools = '["browser_navigate","browser_navigate_back","browser_snapshot","browser_click","browser_press_key","browser_wait_for","browser_tabs"]';

        return "job_browser={command={$command},args={$args},enabled_tools={$tools}}";
    }

    private function openCodeText(string $output): string
    {
        $text = '';
        foreach (explode("\n", $output) as $line) {
            $event = json_decode($line, true);
            if (($event['type'] ?? null) === 'text') {
                $text .= $event['part']['text'] ?? '';
            }
        }

        return $text;
    }

    public function isolatedEnvironment(): array
    {
        $allowed = [
            'HOME', 'USER', 'LOGNAME', 'SHELL', 'PATH', 'LANG', 'LC_ALL', 'TMPDIR', 'TMP', 'TEMP',
            'CODEX_HOME', 'HERMES_HOME', 'XDG_CONFIG_HOME', 'XDG_DATA_HOME', 'XDG_CACHE_HOME',
            'SSL_CERT_FILE', 'SSL_CERT_DIR',
        ];

        return array_fill_keys(array_diff(array_keys(getenv() + $_SERVER + $_ENV), $allowed), false);
    }
}
