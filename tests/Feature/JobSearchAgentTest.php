<?php

namespace Tests\Feature;

use App\Enums\CodingAgent;
use App\Services\JobSearch\JobSearchAgent;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class JobSearchAgentTest extends TestCase
{
    #[DataProvider('agents')]
    public function test_selected_agent_uses_its_cli_and_returns_structured_decisions(CodingAgent $agent, string $command): void
    {
        config(['search.executables.'.$agent->value => PHP_BINARY]);

        $decisions = [['id' => 0, 'result' => 'match', 'reason' => '<b>Laravel</b>&nbsp;duties fit.']];
        $output = json_encode(['decisions' => $decisions]);

        Process::fake(function (PendingProcess $process) use ($agent, $output) {
            if ($agent === CodingAgent::Codex) {
                File::put($process->path.'/result.json', $output);

                return '';
            }

            return $agent === CodingAgent::OpenCode
                ? json_encode(['type' => 'text', 'part' => ['text' => $output]])
                : $output;
        });

        $result = (new JobSearchAgent)->assess($agent, ['name' => 'Development'], [
            ['title' => 'Developer', 'description' => 'Build Laravel applications'],
        ], microtime(true) + 10);

        $this->assertSame([['result' => 'match', 'reason' => 'Laravel duties fit.']], $result);
        Process::assertRan(fn (PendingProcess $process) => $process->command[0] === PHP_BINARY
            && $process->command[1] === $command
            && ! in_array('--profile', $process->command, true));
    }

    public static function agents(): array
    {
        return [
            'Codex' => [CodingAgent::Codex, 'exec'],
            'Hermes' => [CodingAgent::Hermes, '--ignore-rules'],
            'OpenCode' => [CodingAgent::OpenCode, 'run'],
        ];
    }
}
