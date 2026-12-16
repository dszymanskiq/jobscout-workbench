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

    public function availability(CodingAgent $agent): string
    {
        $executable = $this->executable($agent);
        if ($executable === null) {
            return 'missing';
        }

        if ($agent === CodingAgent::Codex) {
            try {
                $login = Process::path(sys_get_temp_dir())->env($this->isolatedEnvironment())
                    ->timeout(3)->run([$executable, 'login', 'status']);
            } catch (ProcessTimedOutException|ProcessRuntimeException) {
                return 'check_failed';
            }

            if ($login->failed()) {
                $message = $login->output().' '.$login->errorOutput();

                return Str::contains($message, ['not logged in', 'not signed in'], ignoreCase: true)
                    ? 'sign_in_required'
                    : 'check_failed';
            }

            return 'available';
        }

        return 'installed';
    }

    public function run(CodingAgent $agent, string $prompt, float $deadline, bool $browse): array
    {
        $executable = $this->executable($agent)
            ?? throw new CodingAgentException("{$agent->name} is unavailable on the worker.");

        $directory = sys_get_temp_dir().'/jobscout-agent-'.Str::random(24);
        File::makeDirectory($directory, 0700);

        try {
            [$command, $input, $environment] = match ($agent) {
                CodingAgent::Codex => [[
                    $executable,
                    ...($browse ? ['exec', '--dangerously-bypass-approvals-and-sandbox'] : ['--ask-for-approval', 'never', 'exec', '--sandbox', 'read-only']),
                    '--skip-git-repo-check', '--ephemeral', '--ignore-rules',
                    '--disable', 'shell_tool', '--disable', 'unified_exec',
                    '--disable', 'apps', '--disable', 'plugins', '--disable', 'multi_agent',
                    '-c', 'skills.config=[]',
                    ...($browse ? $this->codexBrowserOptions() : ['-c', 'web_search="disabled"', '-c', 'mcp_servers={}']),
                    '--output-last-message', $directory.'/result.json', '-',
                ], $prompt, []],
                CodingAgent::Hermes => [[
                    $executable, 'chat', '--ignore-rules', '--toolsets', $browse ? 'browser' : 'todo',
                    '--quiet', '--oneshot', '--query-file', '-',
                ], $prompt, []],
                CodingAgent::OpenCode => [[
                    $executable, 'run', '--auto', '--dir', $directory, '--format', 'json',
                ], $prompt, [
                    'OPENCODE_CONFIG_CONTENT' => json_encode([
                        'permission' => $browse ? ['*' => 'deny', 'webfetch' => 'allow'] : ['*' => 'deny'],
                        'share' => 'disabled',
                    ], JSON_THROW_ON_ERROR),
                    'OPENCODE_DISABLE_PROJECT_CONFIG' => '1',
                ]],
            };

            $seconds = (int) ceil($deadline - microtime(true));
            if ($seconds < 1) {
                throw new CodingAgentException('The task time budget was reached.');
            }

            try {
                $process = Process::path($directory)
                    ->env($environment + $this->isolatedEnvironment())
                    ->input($input)
                    ->timeout($seconds)
                    ->run($command);
            } catch (ProcessTimedOutException $exception) {
                throw new CodingAgentException("{$agent->name} exceeded the time budget.", previous: $exception);
            } catch (ProcessRuntimeException $exception) {
                throw new CodingAgentException("{$agent->name} could not start on the worker.", previous: $exception);
            }

            if ($process->failed()) {
                throw new CodingAgentException("{$agent->name} could not complete its task. Check the worker’s agent login and configuration.");
            }

            $output = match ($agent) {
                CodingAgent::Codex => is_file($directory.'/result.json') ? File::get($directory.'/result.json') : '',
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

    private function codexBrowserOptions(): array
    {
        $browser = config('search.browser_executable') ?: (new ExecutableFinder)->find('playwright-mcp');
        if (! $browser) {
            return ['-c', 'web_search="live"', '-c', 'mcp_servers={}'];
        }

        $command = json_encode($browser, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $args = '["--headless","--isolated","--no-webmcp","--image-responses","omit"]';
        $tools = '["browser_navigate","browser_navigate_back","browser_snapshot","browser_click","browser_press_key","browser_wait_for","browser_tabs"]';

        return [
            '-c', 'web_search="disabled"',
            '-c', "mcp_servers={job_browser={command={$command},args={$args},enabled_tools={$tools}}}",
        ];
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

    private function isolatedEnvironment(): array
    {
        $allowed = [
            'HOME', 'USER', 'LOGNAME', 'SHELL', 'PATH', 'LANG', 'LC_ALL', 'TMPDIR', 'TMP', 'TEMP',
            'CODEX_HOME', 'HERMES_HOME', 'XDG_CONFIG_HOME', 'XDG_DATA_HOME', 'XDG_CACHE_HOME',
            'SSL_CERT_FILE', 'SSL_CERT_DIR',
        ];

        return array_fill_keys(array_diff(array_keys(getenv() + $_SERVER + $_ENV), $allowed), false);
    }
}
