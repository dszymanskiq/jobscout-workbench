<?php

namespace Tests\Feature;

use App\Enums\CodingAgent;
use App\Models\JobSearchRun;
use App\Models\JobType;
use App\Models\User;
use App\Services\JobSearch\JinaReaderBudget;
use App\Services\JobSearch\JobSearch;
use App\Services\JobSearch\JobSearchAgent;
use App\Services\JobSearch\PublicJobPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Psr\Http\Message\UriInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeout;
use Symfony\Component\Process\Process as SymfonyProcess;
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
            $url = $this->toolUrl($process);

            $this->mcp($url, 'tools/list')->assertOk()
                ->assertJsonPath('result.tools.0.name', 'check_job_duplicates')
                ->assertJsonPath('result.tools.0.annotations.readOnlyHint', true)
                ->assertJsonPath('result.tools.1.name', 'save_job_offers')
                ->assertJsonPath('result.tools.2.name', 'report_job_source_progress')
                ->assertJsonPath('result.tools.3.name', 'read_public_job_page');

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

            File::put($process->path.'/result.json', '{"sources":[]}');

            return '';
        });

        $this->assertSame(['sources' => []], app(JobSearchAgent::class)->search($current, [], 10, microtime(true) + 60));
        $this->assertDatabaseCount('job_offers', 33);
    }

    public function test_reader_uses_only_public_urls_from_the_active_source_and_attempts_each_once(): void
    {
        $run = $this->runFor(User::factory()->create(), 'Search', 'running');
        $run->update(['sources' => [
            ['name' => 'First board', 'url' => 'https://example.com/jobs'],
            ['name' => 'Second board', 'url' => 'https://another.example/jobs'],
        ]]);
        $url = URL::temporarySignedRoute('job-search-runs.tools', now()->addMinute(), ['runId' => $run->id], absolute: false);
        $listingUrl = 'https://example.com/jobs/123?page=1';
        $this->mock(PublicJobPage::class)->shouldReceive('isReaderEligible')->once()
            ->withArgs(fn (UriInterface $uri) => (string) $uri === $listingUrl)->andReturnTrue();
        Http::preventStrayRequests();
        Http::fake(['https://r.jina.ai/' => Http::response(['data' => [
            'httpStatus' => 200, 'finalUrl' => $listingUrl, 'content' => '# Developer position',
        ]])]);

        $input = ['source' => 0, 'url' => $listingUrl, 'reason' => 'unreadable_content'];
        $this->readPage($url, $input)->assertOk()->assertJsonPath('result.isError', true);
        $this->progress($url, ['source' => 0, 'status' => 'searching'])->assertOk();
        $this->readPage($url, array_replace($input, ['url' => 'https://another.example/jobs']))
            ->assertOk()->assertJsonPath('result.isError', true);
        $this->readPage($url, array_replace($input, ['url' => $listingUrl.'&access_token=secret']))
            ->assertOk()->assertJsonPath('result.isError', true);
        $this->readPage($url, $input)->assertOk()->assertJsonPath('result.structuredContent', [
            'status' => 'read', 'provider' => 'jina_reader', 'url' => $listingUrl, 'content' => '# Developer position',
            'shared_requests_remaining' => 19, 'run_requests_last_minute' => 1,
        ]);
        Http::assertSent(fn ($request) => $request->url() === 'https://r.jina.ai/'
            && $request->data() === ['url' => $listingUrl] && ! $request->hasHeader('Authorization'));
        $this->readPage($url, $input)->assertOk()->assertJsonPath('result.isError', true);
        $this->progress($url, ['source' => 0, 'status' => 'exhausted'])->assertOk();
        $this->readPage($url, ['source' => 1, 'url' => 'https://another.example/jobs', 'reason' => 'browser_timeout'])
            ->assertOk()->assertJsonPath('result.isError', true);
        Http::assertSentCount(1);
    }

    public function test_reader_falls_back_for_401_403_429_and_keeps_auth_gates_out_of_jina(): void
    {
        $run = $this->runFor(User::factory()->create(), 'Search', 'running');
        $url = URL::temporarySignedRoute('job-search-runs.tools', now()->addMinute(), ['runId' => $run->id], absolute: false);
        $this->app->instance(PublicJobPage::class, new class extends PublicJobPage
        {
            protected function fetch(UriInterface $url): ?array
            {
                return match ($url->getPath()) {
                    '/jobs/cloudflare' => [
                        'status' => 403,
                        'headers' => ['content-type' => 'text/html; charset=UTF-8', 'cf-mitigated' => 'challenge'],
                        'body' => '<title>Just a moment...</title><p>Verify you are human. Enable JavaScript and cookies to continue.</p>',
                    ],
                    '/jobs/unauthorized' => [
                        'status' => 401,
                        'headers' => ['content-type' => 'text/html; charset=UTF-8'],
                        'body' => '<title>Unauthorized</title>',
                    ],
                    '/jobs/rate-limited' => [
                        'status' => 429,
                        'headers' => ['content-type' => 'text/html; charset=UTF-8'],
                        'body' => '<title>Too many requests</title>',
                    ],
                    '/jobs/sign-in' => [
                        'status' => 403,
                        'headers' => ['content-type' => 'text/html; charset=UTF-8'],
                        'body' => '<title>Sign in</title><p>Please sign in to continue.</p>',
                    ],
                    '/jobs/authenticated' => [
                        'status' => 403,
                        'headers' => ['content-type' => 'text/html; charset=UTF-8', 'www-authenticate' => 'Basic realm="jobs"'],
                        'body' => '<title>Access denied</title>',
                    ],
                    '/jobs/unauthorized-sign-in' => [
                        'status' => 401,
                        'headers' => ['content-type' => 'text/html; charset=UTF-8'],
                        'body' => '<title>Sign in</title>',
                    ],
                    '/jobs/unauthorized-authenticated' => [
                        'status' => 401,
                        'headers' => ['content-type' => 'text/html; charset=UTF-8', 'www-authenticate' => 'Bearer realm="jobs"'],
                        'body' => '<title>Unauthorized</title>',
                    ],
                    '/jobs/not-found' => [
                        'status' => 404,
                        'headers' => ['content-type' => 'text/html; charset=UTF-8'],
                        'body' => '<title>Not found</title>',
                    ],
                };
            }
        });
        Http::preventStrayRequests();
        Http::fake(['https://r.jina.ai/' => fn ($request) => Http::response(['data' => [
            'httpStatus' => 200, 'finalUrl' => $request->data()['url'], 'content' => '# Developer position',
        ]])]);
        $this->progress($url, ['source' => 0, 'status' => 'searching'])->assertOk();

        foreach (['/jobs/sign-in', '/jobs/authenticated', '/jobs/unauthorized-sign-in', '/jobs/unauthorized-authenticated', '/jobs/not-found'] as $path) {
            $this->readPage($url, ['source' => 0, 'url' => 'https://example.com'.$path, 'reason' => 'access_denied'])
                ->assertOk()->assertJsonPath('result.isError', true);
        }
        Http::assertNothingSent();

        foreach (['/jobs/cloudflare', '/jobs/unauthorized', '/jobs/rate-limited'] as $path) {
            $this->readPage($url, ['source' => 0, 'url' => 'https://example.com'.$path, 'reason' => 'access_denied'])
                ->assertOk()
                ->assertJsonPath('result.structuredContent.status', 'read')
                ->assertJsonPath('result.structuredContent.content', '# Developer position');
        }
        Http::assertSentCount(3);
    }

    public function test_reader_checks_http_200_sign_in_gates_before_sending_a_url_to_jina(): void
    {
        $run = $this->runFor(User::factory()->create(), 'Search', 'running');
        $url = URL::temporarySignedRoute('job-search-runs.tools', now()->addMinute(), ['runId' => $run->id], absolute: false);
        $this->app->instance(PublicJobPage::class, new class extends PublicJobPage
        {
            protected function fetch(UriInterface $url): ?array
            {
                return [
                    'status' => 200,
                    'headers' => ['content-type' => 'text/html; charset=UTF-8'],
                    'body' => match ($url->getPath()) {
                        '/jobs/1' => '<title>Sign in</title><p>Please enter your email.</p>',
                        '/jobs/2' => '<title>Developer</title><p>Sign <strong>in</strong> to view this job.</p>',
                        '/jobs/3' => '<title>Developer</title><p>Zaloguj się, aby zobaczyć ofertę.</p>',
                        default => '<title>Developer</title><nav><a>Sign in</a></nav><h1>Developer</h1><p>Build websites.</p><a>Sign in to apply</a>',
                    },
                ];
            }
        });
        $publicUrl = 'https://example.com/jobs/4';
        Http::preventStrayRequests();
        Http::fake(['https://r.jina.ai/' => Http::response(['data' => [
            'httpStatus' => 200, 'finalUrl' => $publicUrl, 'content' => '# Developer position',
        ]])]);
        $this->progress($url, ['source' => 0, 'status' => 'searching'])->assertOk();

        foreach ([1, 2, 3] as $listing) {
            $this->readPage($url, ['source' => 0, 'url' => "https://example.com/jobs/$listing", 'reason' => 'browser_timeout'])
                ->assertOk()->assertJsonPath('result.isError', true);
        }
        Http::assertNothingSent();

        $this->readPage($url, ['source' => 0, 'url' => $publicUrl, 'reason' => 'unreadable_content'])
            ->assertOk()->assertJsonPath('result.structuredContent.content', '# Developer position');
        Http::assertSentCount(1);
    }

    public function test_reader_budget_reports_shared_usage_and_the_time_to_the_next_slot(): void
    {
        $start = now()->startOfSecond();
        $this->travelTo($start);
        $owner = User::factory()->create();
        $first = $this->runFor($owner, 'First', 'running');
        $second = $this->runFor($owner, 'Second', 'running');
        $third = $this->runFor($owner, 'Third', 'running');
        $budget = app(JinaReaderBudget::class);

        for ($request = 0; $request < 11; $request++) {
            $this->assertSame('reserved', $budget->reserve($first->id)['status']);
        }
        $this->travelTo($start->copy()->addSeconds(10));
        for ($request = 0; $request < 9; $request++) {
            $this->assertSame('reserved', $budget->reserve($second->id)['status']);
        }
        $this->assertSame([
            'status' => 'rate_limited',
            'shared_requests_remaining' => 0,
            'run_requests_last_minute' => 9,
            'retry_after_seconds' => 50,
        ], $budget->reserve($second->id));
        $this->travelTo($start->copy()->addSeconds(59));
        $this->assertSame(1, $budget->reserve($third->id)['retry_after_seconds']);
        $this->travelTo($start->copy()->addMinute());
        $this->assertSame([
            'status' => 'reserved',
            'shared_requests_remaining' => 10,
            'run_requests_last_minute' => 1,
        ], $budget->reserve($third->id));
    }

    public function test_reader_accepts_more_than_ten_sources_in_one_run(): void
    {
        $run = $this->runFor(User::factory()->create(), 'Search', 'running');
        $sources = array_map(fn (int $index) => ['name' => "Board $index", 'url' => "https://board-$index.example/jobs"], range(0, 10));
        $run->update(['sources' => $sources]);
        $url = URL::temporarySignedRoute('job-search-runs.tools', now()->addMinute(), ['runId' => $run->id], absolute: false);
        $this->mock(PublicJobPage::class)->shouldReceive('isReaderEligible')->times(11)->andReturnTrue();
        Http::preventStrayRequests();
        Http::fake(['https://r.jina.ai/' => fn ($request) => Http::response(['data' => [
            'httpStatus' => 200, 'finalUrl' => $request->data()['url'], 'content' => '# Developer position',
        ]])]);

        foreach ($sources as $index => $source) {
            $this->progress($url, ['source' => $index, 'status' => 'searching'])->assertOk();
            $this->readPage($url, ['source' => $index, 'url' => $source['url'], 'reason' => 'unreadable_content'])
                ->assertOk()->assertJsonPath('result.structuredContent.status', 'read')
                ->assertJsonPath('result.structuredContent.run_requests_last_minute', $index + 1);
            $this->progress($url, ['source' => $index, 'status' => 'exhausted'])->assertOk();
        }

        Http::assertSentCount(11);
    }

    public function test_jina_budget_preserves_capacity_for_competing_runs_and_reclaims_unused_shares(): void
    {
        $start = now()->startOfSecond();
        $this->travelTo($start);
        $owner = User::factory()->create();
        $first = $this->runFor($owner, 'First', 'running');
        $second = $this->runFor($owner, 'Second', 'running');
        $third = $this->runFor($owner, 'Third', 'running');
        $budget = app(JinaReaderBudget::class);

        for ($request = 0; $request < 9; $request++) {
            $this->assertSame('reserved', $budget->reserve($first->id)['status']);
        }
        $this->assertSame('reserved', $budget->reserve($second->id)['status']);
        $this->assertSame('reserved', $budget->reserve($first->id)['status']);
        $this->assertSame([
            'status' => 'shared_capacity',
            'shared_requests_remaining' => 9,
            'run_requests_last_minute' => 10,
            'retry_after_seconds' => 30,
        ], $budget->reserve($first->id));
        $this->assertSame('reserved', $budget->reserve($second->id)['status']);
        $second->update(['status' => 'completed']);
        $this->assertSame('reserved', $budget->reserve($first->id)['status']);
        $this->assertSame('reserved', $budget->reserve($third->id)['status']);
        $this->assertSame('shared_capacity', $budget->reserve($first->id)['status']);

        $this->travelTo($start->copy()->addSeconds(31));
        $this->assertSame('reserved', $budget->reserve($first->id)['status']);
    }

    public function test_jina_page_can_be_revisited_after_a_budget_refusal(): void
    {
        $run = $this->runFor(User::factory()->create(), 'Search', 'running');
        $url = URL::temporarySignedRoute('job-search-runs.tools', now()->addMinute(), ['runId' => $run->id], absolute: false);
        $listingUrl = 'https://example.com/jobs';
        $this->mock(PublicJobPage::class)->shouldReceive('isReaderEligible')->twice()->andReturnTrue();
        $this->mock(JinaReaderBudget::class)->shouldReceive('reserve')->with($run->id)->twice()->andReturn(
            ['status' => 'shared_capacity', 'shared_requests_remaining' => 7, 'run_requests_last_minute' => 10, 'retry_after_seconds' => 12],
            ['status' => 'reserved', 'shared_requests_remaining' => 6, 'run_requests_last_minute' => 11],
        );
        Http::preventStrayRequests();
        Http::fake(['https://r.jina.ai/' => Http::response(['data' => [
            'httpStatus' => 200, 'finalUrl' => $listingUrl, 'content' => '# Developer position',
        ]])]);
        $this->progress($url, ['source' => 0, 'status' => 'searching'])->assertOk();

        $input = ['source' => 0, 'url' => $listingUrl, 'reason' => 'unreadable_content'];
        $this->readPage($url, $input)->assertOk()
            ->assertJsonPath('result.structuredContent.status', 'shared_capacity')
            ->assertJsonPath('result.structuredContent.retry_after_seconds', 12)
            ->assertJsonPath('result.structuredContent.shared_requests_remaining', 7);
        Http::assertNothingSent();
        $this->readPage($url, $input)->assertOk()->assertJsonPath('result.structuredContent.content', '# Developer position');
        $this->readPage($url, $input)->assertOk()->assertJsonPath('result.isError', true);
        Http::assertSentCount(1);
    }

    public function test_reader_rejects_a_challenge_even_when_provider_returns_http_success(): void
    {
        $run = $this->runFor(User::factory()->create(), 'Search', 'running');
        $url = URL::temporarySignedRoute('job-search-runs.tools', now()->addMinute(), ['runId' => $run->id], absolute: false);
        $this->mock(PublicJobPage::class)->shouldReceive('isReaderEligible')->once()->andReturnTrue();
        Http::preventStrayRequests();
        Http::fake(['https://r.jina.ai/' => Http::response(['data' => [
            'httpStatus' => 200,
            'finalUrl' => 'https://example.com/jobs',
            'content' => "# Verify you are human\nEnable JavaScript and cookies to continue.",
        ]])]);
        $this->progress($url, ['source' => 0, 'status' => 'searching'])->assertOk();

        $this->readPage($url, ['source' => 0, 'url' => 'https://example.com/jobs', 'reason' => 'unreadable_content'])
            ->assertOk()->assertJsonPath('result.isError', true);
    }

    public function test_codex_saves_during_the_run_and_returns_only_coverage_at_the_end(): void
    {
        $owner = User::factory()->create();
        $run = $this->runFor($owner, 'Search', 'running');
        $run->update([
            'max_results' => 2,
            'sources' => [
                ['name' => 'Checked board', 'url' => 'https://first.example/jobs'],
                ['name' => 'Inaccessible board', 'url' => 'https://second.example/jobs'],
                ['name' => 'Current board', 'url' => 'https://board.example/jobs'],
                ['name' => 'Later board', 'url' => 'https://later.example/jobs'],
            ],
        ]);
        config(['search.executables.codex' => PHP_BINARY, 'search.tools_base_url' => 'http://worker.test']);

        Process::fake(function (PendingProcess $process) use ($owner, $run) {
            $this->assertStringContainsString('enabled_tools=["check_job_duplicates","save_job_offers","report_job_source_progress","read_public_job_page"]', implode(' ', $process->command));
            $this->assertStringContainsString('Call report_job_source_progress with searching before opening each source', $process->input);
            $this->assertStringContainsString('Include progress with source, pages, and reviewed in each save_job_offers call', $process->input);
            $this->assertStringContainsString('Keep paging after pages with only duplicates.', $process->input);
            $this->assertStringContainsString('Use the receipt\'s remaining count.', $process->input);
            $this->assertStringContainsString('Restart normal browsing at the next source.', $process->input);
            $this->assertStringContainsString('After a browser timeout, a page without readable content, or an HTTP 401, 403, or 429 response, try read_public_job_page once', $process->input);
            $this->assertStringContainsString('Use reason access_denied after those errors.', $process->input);
            $this->assertStringContainsString('An authentication challenge (WWW-Authenticate header) or an explicit sign-in requirement remains an access restriction.', $process->input);
            $this->assertStringNotContainsString('An HTTP 401 or 429, or a sign-in requirement, remains an access restriction.', $process->input);
            $this->assertStringContainsString('20 requests per rolling minute across runs', $process->input);
            $this->assertStringContainsString('If the reader returns retry_after_seconds, continue normal browsing', $process->input);
            $url = $this->toolUrl($process);
            $candidate = [
                'source' => 2,
                'url' => 'https://board.example/jobs/1',
                'title' => 'Developer',
                'deadline' => '2026-12-31',
            ];

            $this->progress($url, ['source' => 0, 'status' => 'searching'])->assertOk()
                ->assertJsonPath('result.structuredContent.recorded', true);
            $this->progress($url, ['source' => 0, 'status' => 'exhausted', 'pages' => 3, 'reviewed' => 15])->assertOk()
                ->assertJsonPath('result.structuredContent.recorded', true);
            $this->progress($url, ['source' => 0, 'status' => 'searching', 'pages' => 1, 'reviewed' => 5])->assertOk();
            $this->progress($url, ['source' => 1, 'status' => 'unavailable'])->assertOk();
            $this->progress($url, ['source' => 2, 'status' => 'searching', 'pages' => 2])->assertOk();
            $this->actingAs($owner)->get(route('job-search-runs.show', $run, absolute: false))->assertInertia(
                fn (Assert $page) => $page->where('run.status', 'running')->where('run.offerCount', 0)
                    ->where('run.coverage.0.status', 'exhausted')->where('run.coverage.0.pages', 3)
                    ->where('run.coverage.0.reviewed', 15)->where('run.coverage.0.admitted', 0)
                    ->where('run.coverage.1.status', 'unavailable')->where('run.coverage.1.pages', 0)
                    ->where('run.coverage.2.status', 'searching')->where('run.coverage.2.pages', 2)
                    ->where('run.coverage.2.reviewed', null)
                    ->where('run.coverage.3.status', 'pending'),
            );

            $this->save($url, [$candidate], ['source' => 2, 'pages' => 2, 'reviewed' => 7])->assertOk()->assertJsonPath('result.structuredContent', [
                'results' => ['saved'],
                'remaining' => 1,
            ]);
            $this->actingAs($owner)->get(route('job-search-runs.show', $run, absolute: false))->assertInertia(
                fn (Assert $page) => $page->where('run.status', 'running')
                    ->where('run.offerCount', 1)->where('run.coverage.2.admitted', 1)
                    ->where('run.coverage.2.reviewed', 7)
                    ->has('offers.data', 1)->where('offers.data.0.deadline', null),
            );

            $this->save($url, [
                array_replace($candidate, ['url' => $candidate['url'].'///?utm_source=board']),
                array_replace($candidate, ['source' => 9, 'url' => 'https://board.example/jobs/2']),
                array_replace($candidate, ['url' => 'https://board.example/jobs/2', 'deadline_evidence' => 'Apply by December 31.']),
                array_replace($candidate, ['url' => 'https://board.example/jobs/3']),
            ], ['source' => 2, 'pages' => 1, 'reviewed' => 4])->assertOk()->assertJsonPath('result.structuredContent', [
                'results' => ['duplicate', 'invalid', 'saved', 'limit_reached'],
                'remaining' => 0,
            ]);

            $this->actingAs($owner)->get(route('job-search-runs.show', $run, absolute: false))->assertInertia(
                fn (Assert $page) => $page->where('run.status', 'running')->where('run.offerCount', 2)
                    ->where('run.coverage.2.status', 'limit_reached')->where('run.coverage.2.admitted', 2)
                    ->where('run.coverage.2.reviewed', 7)
                    ->where('run.coverage.3.status', 'skipped_limit')->where('run.coverage.3.admitted', 0),
            );

            File::put($process->path.'/result.json', '{"sources":[{"source":2,"status":"limit_reached","pages":1},{"source":3,"status":"skipped"}]}');

            return '';
        });

        app(JobSearch::class)->run($run);

        $this->assertSame('limit_reached', $run->refresh()->finish_reason);
        $this->assertSame(['exhausted', 'unavailable', 'limit_reached', 'skipped_limit'], array_column($run->coverage, 'status'));
        $this->assertSame(2, $run->coverage[2]['pages']);
        $this->assertSame(7, $run->coverage[2]['reviewed']);
        $this->assertSame(2, $run->coverage[2]['admitted']);
        $this->assertSame(1, $run->coverage[2]['duplicates']);
        $this->assertSame(['https://board.example/jobs/1', 'https://board.example/jobs/2'], $run->offers()->orderBy('id')->pluck('listing_url')->all());
        $this->assertSame('2026-12-31', $run->offers()->latest('id')->firstOrFail()->evidence['deadline']);
    }

    public function test_offers_saved_before_a_codex_timeout_survive_and_are_deduplicated_in_another_run(): void
    {
        $owner = User::factory()->create();
        $run = $this->runFor($owner, 'Search', 'running');
        $other = $this->runFor($owner, 'Another job type', 'running');
        $candidate = [
            'source' => 0,
            'url' => 'https://board.example/jobs/1',
            'title' => 'Developer',
            'application' => ['url' => 'https://company.jobs.personio.de/job/2349512', 'questions' => ['Why apply?']],
        ];
        config(['search.executables.codex' => PHP_BINARY, 'search.tools_base_url' => 'http://worker.test']);

        Process::fake(function (PendingProcess $process) use ($candidate) {
            $url = $this->toolUrl($process);
            $this->progress($url, ['source' => 0, 'status' => 'searching', 'pages' => 2])->assertOk()
                ->assertJsonPath('result.structuredContent.recorded', true);
            $this->save($url, [$candidate])->assertOk()
                ->assertJsonPath('result.structuredContent.results.0', 'saved');

            throw new ProcessTimedOutException(
                new SymfonyTimeout(new SymfonyProcess([PHP_BINARY]), SymfonyTimeout::TYPE_GENERAL),
                Process::result(),
            );
        });

        app(JobSearch::class)->run($run);

        $this->assertSame('time_budget', $run->refresh()->finish_reason);
        $this->assertSame('partial', $run->coverage[0]['status']);
        $this->assertSame(2, $run->coverage[0]['pages']);
        $this->assertSame(1, $run->coverage[0]['admitted']);
        $this->assertSame(['Why apply?'], $run->offers()->sole()->evidence['application']['questions']);
        $url = URL::temporarySignedRoute('job-search-runs.tools', now()->addMinute(), ['runId' => $other->id], absolute: false);
        $this->save($url, [array_replace($candidate, ['url' => 'https://second-board.example/another-url'])])->assertOk()
            ->assertJsonPath('result.structuredContent', ['results' => ['duplicate'], 'remaining' => 10]);
    }

    public function test_duplicate_tool_requires_an_unexpired_signature_for_the_active_run(): void
    {
        $owner = User::factory()->create();
        $run = $this->runFor($owner, 'Current', 'running');
        $other = $this->runFor($owner, 'Other', 'running');
        $candidate = [['url' => 'https://example.com/job/1']];
        $progress = ['source' => 0, 'status' => 'searching'];
        $url = URL::temporarySignedRoute('job-search-runs.tools', now()->addMinute(), ['runId' => $run->id], absolute: false);

        $this->lookup(route('job-search-runs.tools', $run->id, absolute: false), $candidate)->assertForbidden();
        $this->save(route('job-search-runs.tools', $run->id, absolute: false), $candidate)->assertForbidden();
        $this->lookup(str_replace('/'.$run->id.'/tools', '/'.$other->id.'/tools', $url), $candidate)->assertForbidden();
        $this->lookup(URL::temporarySignedRoute('job-search-runs.tools', now()->subMinute(), ['runId' => $run->id], absolute: false), $candidate)->assertForbidden();
        $this->lookup($url, array_fill(0, 101, $candidate[0]))->assertOk()->assertJsonPath('result.isError', true);
        $this->progress(route('job-search-runs.tools', $run->id, absolute: false), $progress)->assertForbidden();
        $this->progress($url, array_replace($progress, ['source' => 999]))->assertOk()->assertJsonPath('result.isError', true);
        $this->progress($url, $progress + ['pages' => -1])->assertOk()->assertJsonPath('result.isError', true);

        $offer = ['source' => 0, 'url' => $candidate[0]['url'], 'title' => 'Developer'];
        $this->save($url, [$offer], ['source' => 0, 'pages' => 1, 'reviewed' => -1])
            ->assertOk()->assertJsonPath('result.isError', true);
        $this->assertSame(0, $run->offers()->count());
        $this->save($url, [$offer], ['source' => 9, 'pages' => 1, 'reviewed' => 9])
            ->assertOk()->assertJsonPath('result.structuredContent.results.0', 'saved');
        $this->assertNull($run->refresh()->coverage[0]['reviewed']);

        $run->update(['status' => 'completed']);
        $this->lookup($url, $candidate)->assertOk()->assertJsonPath('result.isError', true);
        $this->save($url, $candidate)->assertOk()->assertJsonPath('result.isError', true);
        $this->progress($url, $progress)->assertOk()->assertJsonPath('result.isError', true);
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

    public function test_saving_offers_rejects_sign_in_pages_as_listings_and_keeps_offers_with_gated_applications(): void
    {
        $run = $this->runFor(User::factory()->create(), 'Search', 'running');
        $url = URL::temporarySignedRoute('job-search-runs.tools', now()->addMinute(), ['runId' => $run->id], absolute: false);
        $login = 'https://login.pracuj.pl/?oid=1234';
        $publicForm = 'https://company.example/jobs/login-specialist/apply';

        $this->save($url, [
            ['source' => 0, 'url' => $login, 'title' => 'Sign-in page'],
            ['source' => 0, 'url' => 'https://company.example/pl/account/sign-in', 'title' => 'Another sign-in page'],
            [
                'source' => 0, 'url' => 'https://www.pracuj.pl/praca/developer,oferta,1234', 'title' => 'Developer',
                'application' => ['status' => 'public_page', 'url' => $login, 'questions' => ['Why apply?']],
            ],
            [
                'source' => 0, 'url' => 'https://company.example/jobs/manager', 'title' => 'Manager',
                'application' => ['status' => 'sign_in_required', 'url' => 'https://company.example/application/start'],
            ],
            [
                'source' => 0, 'url' => 'https://company.example/jobs/login-specialist', 'title' => 'Login Specialist',
                'application' => ['status' => 'public_page', 'url' => $publicForm],
            ],
        ])->assertOk()->assertJsonPath('result.structuredContent', [
            'results' => ['invalid', 'invalid', 'saved', 'saved', 'saved'],
            'remaining' => 7,
        ]);

        $offers = $run->offers()->orderBy('id')->get();
        $this->assertSame('https://www.pracuj.pl/praca/developer,oferta,1234', $offers[0]->listing_url);
        $this->assertSame('sign_in_required', $offers[0]->evidence['application']['status']);
        $this->assertNull($offers[0]->evidence['application']['url']);
        $this->assertSame(['Why apply?'], $offers[0]->applicationQuestions());
        $this->assertNull($offers[1]->evidence['application']['url']);
        $this->assertSame($publicForm, $offers[2]->evidence['application']['url']);
    }

    public function test_sign_in_link_cleanup_preserves_listings_questions_and_public_application_links(): void
    {
        $run = $this->runFor(User::factory()->create(), 'Previous search');
        $publicForm = 'https://company.example/jobs/42/apply';
        foreach ([
            'https://login.pracuj.pl/?oid=1234',
            'https://www.pracuj.pl/aplikuj/test,oferta,1234',
            'https://www.olx.pl/oferta/praca/aplikuj/test.html',
            $publicForm,
        ] as $index => $applicationUrl) {
            $this->saveOffer($run, 'https://board.example/jobs/'.($index + 1), $applicationUrl, $applicationUrl === $publicForm ? 'public_page' : 'email_gate');
        }
        $first = $run->offers()->oldest('id')->firstOrFail();
        $first->update(['evidence' => [
            'application' => ['status' => 'email_gate', 'url' => 'https://login.pracuj.pl/?oid=1234', 'questions' => ['Why apply?']],
            'fit' => 'Relevant experience',
        ]]);

        $migration = require database_path('migrations/2026_12_18_120000_remove_sign_in_links_from_job_applications.php');
        $migration->up();
        $migration->up();

        $this->assertSame('https://board.example/jobs/1', $first->refresh()->listing_url);
        $this->assertSame('Relevant experience', $first->evidence['fit']);
        $this->assertSame(['Why apply?'], $first->applicationQuestions());
        $offers = $run->offers()->orderBy('id')->get();
        $this->assertSame([
            'sign_in_required', 'sign_in_required', 'sign_in_required', 'public_page',
        ], $offers->map(fn ($offer) => $offer->evidence['application']['status'])->all());
        $this->assertSame([null, null, null, $publicForm], $offers->map(fn ($offer) => $offer->evidence['application']['url'])->all());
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

    private function saveOffer(JobSearchRun $run, string $url, ?string $applicationUrl = null, ?string $applicationStatus = null): void
    {
        $run->offers()->create([
            'job_type_id' => $run->job_type_id,
            'title' => 'Senior PHP Developer',
            'employer' => 'Company',
            'listing_url' => $url,
            'url_hash' => hash('sha256', $url),
            'evidence' => ['application' => ['url' => $applicationUrl, 'status' => $applicationStatus]],
            'admitted_at' => now(),
        ]);
    }

    private function lookup(string $url, array $candidates): TestResponse
    {
        return $this->mcp($url, 'tools/call', ['name' => 'check_job_duplicates', 'arguments' => ['candidates' => $candidates]]);
    }

    private function save(string $url, array $offers, ?array $progress = null): TestResponse
    {
        $arguments = ['offers' => $offers];
        if ($progress !== null) {
            $arguments['progress'] = $progress;
        }

        return $this->mcp($url, 'tools/call', ['name' => 'save_job_offers', 'arguments' => $arguments]);
    }

    private function progress(string $url, array $progress): TestResponse
    {
        return $this->mcp($url, 'tools/call', ['name' => 'report_job_source_progress', 'arguments' => $progress]);
    }

    private function readPage(string $url, array $input): TestResponse
    {
        return $this->mcp($url, 'tools/call', ['name' => 'read_public_job_page', 'arguments' => $input]);
    }

    private function toolUrl(PendingProcess $process): string
    {
        preg_match('~jobscout=\{url="http://worker.test([^"]+)"~', implode(' ', $process->command), $match);
        $this->assertNotEmpty($match);

        return $match[1];
    }

    private function mcp(string $url, string $method, array $params = []): TestResponse
    {
        return $this->postJson($url, ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params], [
            'Accept' => 'application/json, text/event-stream',
            'MCP-Protocol-Version' => '2025-11-25',
        ]);
    }
}
