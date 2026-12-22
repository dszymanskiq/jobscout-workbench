<?php

namespace Tests\Feature;

use App\Enums\CodingAgent;
use App\Models\JobSearchRun;
use App\Services\CodingAgentRunner;
use App\Services\JobSearch\JobSearchAgent;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class JobSearchAgentTest extends TestCase
{
    #[DataProvider('agents')]
    public function test_selected_agent_gets_the_configured_pages_and_search_instructions(CodingAgent $agent, string $command): void
    {
        config([
            'search.executables.'.$agent->value => PHP_BINARY,
            'search.browser_executable' => '/worker/playwright-mcp',
        ]);
        $run = new JobSearchRun([
            'agent' => $agent,
            'agent_model' => 'example-model',
            'profile' => [
                'name' => 'Backend development',
                'criteria' => 'PHP and API development',
                'location_rules' => 'Remote from Poland',
                'exclusions' => ['Office only'],
                'allow_other_websites' => false,
            ],
            'sources' => [[
                'name' => 'Job board',
                'url' => 'https://board.example/jobs',
                'search_url' => 'https://board.example/jobs?category=php',
                'search_instructions' => 'Keep the PHP filter and increment pn.',
            ], [
                'name' => 'Another board',
                'url' => 'https://second.example/jobs',
            ]],
        ]);
        $report = [
            'offers' => [['url' => 'https://board.example/jobs/2', 'title' => 'Developer']],
            'sources' => [['source' => 0, 'status' => 'exhausted']],
        ];
        $output = json_encode($report);

        Process::fake(function (PendingProcess $process) use ($agent, $output, $run) {
            $prompt = $process->input;
            $modelFlag = array_search('--model', $process->command, true);
            $this->assertNotFalse($modelFlag);
            $this->assertSame('example-model', $process->command[$modelFlag + 1]);
            $instructions = json_decode(str($prompt)->afterLast("\n\n")->value(), true);
            $this->assertStringContainsString("Follow the source's pagination", $prompt);
            $this->assertStringContainsString('Reuse one results tab across sources and a second tab for listings', $prompt);
            $this->assertStringContainsString('outside the configured sites only if job_type.allow_other_websites is true', $prompt);
            $this->assertStringContainsString('inline or behind a control such as Apply or Join', $prompt);
            $this->assertStringContainsString('leave all fields blank', $prompt);
            $this->assertStringContainsString('contract type, and expected salary', $prompt);
            $this->assertSame('https://board.example/jobs?category=php', $instructions['sources'][0]['starting_url']);
            $this->assertSame('Keep the PHP filter and increment pn.', $instructions['sources'][0]['search_instructions']);
            $this->assertNull($instructions['sources'][1]['search_instructions']);
            $this->assertStringContainsString('current source\'s configuration to that source only', $prompt);
            $this->assertStringContainsString('Search public listings for job_type.name', $prompt);
            $this->assertStringNotContainsString('check_job_duplicates', $prompt);
            $this->assertSame($run->profile, $instructions['job_type']);
            $this->assertSame(3, $instructions['max_offers']);
            $this->assertSame(['https://board.example/jobs/1'], $instructions['previously_saved_urls']);

            if ($agent === CodingAgent::Codex) {
                $this->assertSame([PHP_BINARY, 'exec', '--dangerously-bypass-approvals-and-sandbox'], array_slice($process->command, 0, 3));
                $this->assertNotContains('--ask-for-approval', $process->command);
                $this->assertNotContains('--sandbox', $process->command);
                $this->assertContains('web_search="disabled"', $process->command);
                $this->assertStringContainsString('command="/worker/playwright-mcp"', implode(' ', $process->command));
                $this->assertStringContainsString('"--headless","--isolated"', implode(' ', $process->command));
                $this->assertStringContainsString('search-tab-limit.cjs', implode(' ', $process->command));
                $this->assertStringContainsString('browser_click', implode(' ', $process->command));
                File::put($process->path.'/result.json', $output);

                return '';
            }

            if ($agent === CodingAgent::Hermes) {
                $this->assertContains('browser', $process->command);

                return $output;
            }

            $this->assertSame([PHP_BINARY, 'run', '--auto'], array_slice($process->command, 0, 3));
            $config = json_decode($process->environment['OPENCODE_CONFIG_CONTENT'], true);
            $this->assertSame(['*' => 'deny', 'webfetch' => 'allow'], $config['permission']);

            return json_encode(['type' => 'text', 'part' => ['text' => $output]]);
        });

        $result = (app(JobSearchAgent::class))->search($run, ['https://board.example/jobs/1'], 3, microtime(true) + 60);

        $this->assertSame($report, $result);
        Process::assertRan(fn (PendingProcess $process) => $process->command[0] === PHP_BINARY
            && in_array($command, $process->command, true)
            && ! in_array('--profile', $process->command, true));
    }

    public function test_codex_search_can_use_an_isolated_context_in_local_chrome(): void
    {
        config([
            'search.executables.codex' => PHP_BINARY,
            'search.browser_executable' => '/worker/playwright-mcp',
            'search.browser_cdp_endpoint' => 'http://127.0.0.1:9222',
        ]);

        Process::fake(function (PendingProcess $process) {
            $command = implode(' ', $process->command);
            $this->assertStringContainsString('"--cdp-endpoint","http://127.0.0.1:9222","--isolated"', $command);
            $this->assertStringNotContainsString('"--headless"', $command);
            File::put($process->path.'/result.json', '{"offers":[]}');

            return '';
        });

        $this->assertSame(['offers' => []], app(CodingAgentRunner::class)->run(
            CodingAgent::Codex,
            'Search public job listings.',
            microtime(true) + 60,
            browse: true,
        ));
    }

    public static function agents(): array
    {
        return [
            'Codex' => [CodingAgent::Codex, 'exec'],
            'Hermes' => [CodingAgent::Hermes, '--ignore-rules'],
            'OpenCode' => [CodingAgent::OpenCode, 'run'],
        ];
    }

    #[DataProvider('agents')]
    public function test_a_writing_task_uses_the_selected_agent_without_browsing(CodingAgent $agent, string $command): void
    {
        config(['search.executables.'.$agent->value => PHP_BINARY]);
        $draft = ['body' => "Dear hiring team,\n\nKind regards"];
        $output = json_encode($draft);

        $prompt = 'Write a letter using this private candidate information.';
        Process::fake(function (PendingProcess $process) use ($agent, $output, $command, $prompt) {
            $this->assertContains($command, $process->command);
            $this->assertNotContains('--model', $process->command);
            $this->assertSame($prompt, $process->input);
            $this->assertStringNotContainsString($prompt, implode(' ', $process->command));

            if ($agent === CodingAgent::Codex) {
                $this->assertContains('web_search="disabled"', $process->command);
                $this->assertContains('mcp_servers={}', $process->command);
                File::put($process->path.'/result.json', $output);

                return '';
            }

            if ($agent === CodingAgent::Hermes) {
                $this->assertContains('todo', $process->command);
                $this->assertContains('--query-file', $process->command);
                $this->assertNotContains('browser', $process->command);

                return $output;
            }

            $config = json_decode($process->environment['OPENCODE_CONFIG_CONTENT'], true);
            $this->assertSame(['*' => 'deny'], $config['permission']);

            return json_encode(['type' => 'text', 'part' => ['text' => $output]]);
        });

        $this->assertSame($draft, app(CodingAgentRunner::class)->run($agent, $prompt, microtime(true) + 60, browse: false));
    }
}
