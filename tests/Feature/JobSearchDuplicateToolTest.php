<?php

namespace Tests\Feature;

use App\Enums\CodingAgent;
use App\Models\JobSearchRun;
use App\Models\JobType;
use App\Models\User;
use App\Services\JobSearch\JobSearch;
use App\Services\JobSearch\JobSearchAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class JobSearchDuplicateToolTest extends TestCase
{
    use RefreshDatabase;

    public function test_codex_search_receives_a_signed_tool_and_checks_the_owners_full_history(): void
    {
        $owner = User::factory()->create();
        $history = $this->runFor($owner, 'Imported history', 'completed');
        $savedUrl = 'https://www.pracuj.pl/praca/original,oferta,1234567';
        $this->saveOffer($history, $savedUrl, 'https://company.jobs.personio.de/job/2349512');
        $current = $this->runFor($owner, 'Current search', 'running');
        for ($i = 1; $i <= 31; $i++) {
            $this->saveOffer($current, 'https://board.example/jobs/'.$i);
        }
        $this->saveOffer($this->runFor(User::factory()->create(), 'Another user'), 'https://board.example/jobs/private');

        config(['search.executables.codex' => PHP_BINARY, 'search.tools_base_url' => 'http://worker.test']);
        Process::fake(function (PendingProcess $process) use ($savedUrl) {
            $this->assertStringContainsString('Batch-check listing URLs with check_job_duplicates as soon as you have them, before opening listings when possible', $process->input);
            $this->assertStringContainsString('Recheck with any vacancy-specific application_url before collecting questions', $process->input);
            preg_match('~jobscout=\{url="http://worker.test([^"]+)"~', implode(' ', $process->command), $match);
            $this->assertNotEmpty($match);
            $url = $match[1];

            $this->mcp($url, 'tools/list')->assertOk()
                ->assertJsonPath('result.tools.0.name', 'check_job_duplicates')
                ->assertJsonPath('result.tools.0.annotations.readOnlyHint', true);

            $this->lookup($url, [
                ['url' => $savedUrl.'?utm_source=newsletter#details'],
                ['url' => 'https://pracuj.pl/praca/renamed,oferta,1234567'],
                ['url' => 'https://another-board.example/one', 'application_url' => 'https://company.jobs.personio.de/job/2349512/apply?_pc=3173170'],
                ['url' => 'https://another-board.example/two', 'employer' => ' Company ', 'title' => 'SENIOR PHP Developer'],
                ['url' => 'https://board.example/jobs/private'],
            ])->assertOk()->assertJsonPath('result.structuredContent.results', [
                ['status' => 'already_saved', 'reason' => 'listing_url', 'saved_url' => $savedUrl],
                ['status' => 'already_saved', 'reason' => 'vacancy_id', 'saved_url' => $savedUrl],
                ['status' => 'already_saved', 'reason' => 'vacancy_id', 'saved_url' => $savedUrl],
                ['status' => 'possible_duplicate', 'reason' => 'employer_and_title', 'saved_url' => 'https://board.example/jobs/31'],
                ['status' => 'new'],
            ]);

            File::put($process->path.'/result.json', '{"offers":[]}');

            return '';
        });

        $this->assertSame(['offers' => []], app(JobSearchAgent::class)->search($current, [], 10, microtime(true) + 60));
        $this->assertDatabaseCount('job_offers', 33);
    }

    public function test_duplicate_tool_requires_an_unexpired_signature_for_the_active_run(): void
    {
        $owner = User::factory()->create();
        $run = $this->runFor($owner, 'Current', 'running');
        $other = $this->runFor($owner, 'Other', 'running');
        $candidate = [['url' => 'https://example.com/job/1']];
        $url = URL::temporarySignedRoute('job-search-runs.tools', now()->addMinute(), ['runId' => $run->id], absolute: false);

        $this->lookup(route('job-search-runs.tools', $run->id, absolute: false), $candidate)->assertForbidden();
        $this->lookup(str_replace('/'.$run->id.'/tools', '/'.$other->id.'/tools', $url), $candidate)->assertForbidden();
        $this->lookup(URL::temporarySignedRoute('job-search-runs.tools', now()->subMinute(), ['runId' => $run->id], absolute: false), $candidate)->assertForbidden();
        $this->lookup($url, array_fill(0, 101, $candidate[0]))->assertOk()->assertJsonPath('result.isError', true);

        $run->update(['status' => 'completed']);
        $this->lookup($url, $candidate)->assertOk()->assertJsonPath('result.isError', true);
    }

    public function test_duplicate_tool_normalizes_url_variants_in_a_batch_without_changing_vacancy_parameters(): void
    {
        $owner = User::factory()->create();
        $history = $this->runFor($owner, 'Imported history');
        $savedUrl = 'https://board.example/jobs/7/?id=42&team=php';
        $this->saveOffer($history, $savedUrl);
        $run = $this->runFor($owner, 'Current', 'running');
        $url = URL::temporarySignedRoute('job-search-runs.tools', now()->addMinute(), ['runId' => $run->id], absolute: false);

        $candidates = [
            ['url' => ' https:///BOARD.EXAMPLE/jobs/7///?id=42&amp;team=php&utm_source=notice#form '],
            ['url' => '//board.example/jobs/./%37?id=42&team=php'],
            ['url' => 'board.example/jobs/7?id=42&team=php'],
            ['url' => 'https://board.example/jobs/7/?id=43&team=php'],
            ['url' => 'https://board.example/jobs//7/?id=42&team=php'],
            ['url' => '/jobs/7?id=42&team=php'],
            ['url' => 'not a URL'],
            ['url' => '   '],
        ];
        $candidates = array_pad($candidates, 100, ['url' => 'https://board.example/jobs/unknown']);

        $this->lookup($url, $candidates)->assertOk()
            ->assertJsonCount(100, 'result.structuredContent.results')
            ->assertJsonPath('result.structuredContent.results.0.saved_url', $savedUrl)
            ->assertJsonPath('result.structuredContent.results.1.status', 'already_saved')
            ->assertJsonPath('result.structuredContent.results.2.status', 'already_saved')
            ->assertJsonPath('result.structuredContent.results.3.status', 'new')
            ->assertJsonPath('result.structuredContent.results.4.status', 'new')
            ->assertJsonPath('result.structuredContent.results.5.status', 'invalid_url')
            ->assertJsonPath('result.structuredContent.results.6.status', 'invalid_url')
            ->assertJsonPath('result.structuredContent.results.7.status', 'invalid_url')
            ->assertJsonPath('result.structuredContent.results.99.status', 'new');
    }

    public function test_saved_offer_admission_rechecks_vacancy_identity_and_keeps_possible_matches(): void
    {
        $owner = User::factory()->create();
        $history = $this->runFor($owner, 'Imported history', 'completed');
        $this->saveOffer($history, 'https://first.example/jobs/one', 'https://company.jobs.personio.de/job/2349512');
        $run = $this->runFor($owner, 'Search', 'running');

        $agent = $this->mock(JobSearchAgent::class);
        $agent->expects('executable')->andReturn('/agent');
        $agent->expects('search')->andReturn([
            'sources' => [['source' => 0, 'status' => 'exhausted']],
            'offers' => [
                [
                    'source' => 0, 'url' => 'https://second.example/jobs/one', 'title' => 'Senior PHP Developer', 'employer' => 'Company',
                    'application' => ['url' => 'https://company.jobs.personio.de/job/2349512/apply?_pc=31'],
                ],
                ['source' => 0, 'url' => 'https://first.example/jobs/one///', 'title' => 'Senior PHP Developer', 'employer' => 'Company'],
                ['source' => 0, 'url' => 'https://second.example/jobs/two', 'title' => 'Senior PHP Developer', 'employer' => 'Company'],
            ],
        ]);

        app(JobSearch::class)->run($run);

        $this->assertSame(2, $run->refresh()->coverage[0]['duplicates']);
        $this->assertSame('https://second.example/jobs/two', $run->offers()->sole()->listing_url);
    }

    private function runFor(User $owner, string $type, string $status = 'completed'): JobSearchRun
    {
        return JobType::create(['name' => $type])->searchRuns()->create([
            'user_id' => $owner->id,
            'agent' => CodingAgent::Codex,
            'max_results' => 10,
            'profile' => ['name' => $type],
            'sources' => [['name' => 'Board', 'url' => 'https://example.com/jobs']],
            'status' => $status,
        ]);
    }

    private function saveOffer(JobSearchRun $run, string $url, ?string $applicationUrl = null): void
    {
        $run->offers()->create([
            'job_type_id' => $run->job_type_id,
            'title' => 'Senior PHP Developer',
            'employer' => 'Company',
            'listing_url' => $url,
            'url_hash' => hash('sha256', $url),
            'evidence' => ['application' => ['url' => $applicationUrl]],
            'admitted_at' => now(),
        ]);
    }

    private function lookup(string $url, array $candidates): TestResponse
    {
        return $this->mcp($url, 'tools/call', ['name' => 'check_job_duplicates', 'arguments' => ['candidates' => $candidates]]);
    }

    private function mcp(string $url, string $method, array $params = []): TestResponse
    {
        return $this->postJson($url, ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params], [
            'Accept' => 'application/json, text/event-stream',
            'MCP-Protocol-Version' => '2025-11-25',
        ]);
    }
}
