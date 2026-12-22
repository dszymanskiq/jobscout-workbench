<?php

namespace Tests\Feature;

use App\Enums\CodingAgent;
use App\Jobs\RunJobSearch;
use App\Models\JobSearchRun;
use App\Models\JobSource;
use App\Models\JobType;
use App\Models\User;
use App\Services\JobSearch\JobSearch;
use App\Services\JobSearch\JobSearchAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use PDOException;
use Tests\TestCase;

class JobSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_job_is_enqueued_for_each_type_and_the_run_snapshots_its_configuration(): void
    {
        $owner = User::factory()->create();
        $settings = $owner->searchSettings()->create(['agent' => CodingAgent::Codex, 'agent_model' => 'codex-example', 'max_results' => 3]);
        $development = JobType::create(['name' => 'Development', 'exclusions' => ['Office only']]);
        $writing = JobType::create(['name' => 'Technical writing']);
        $development->sources()->create([
            'name' => 'Development source',
            'url' => 'https://dev.example/jobs',
            'search_instructions' => 'Open the engineering category.',
        ]);
        $development->sources()->create([
            'name' => 'Duplicate board',
            'url' => 'https://board.example',
            'search_url' => 'https://board.example/jobs',
        ]);
        $writing->sources()->create(['name' => 'Writing source', 'url' => 'https://writing.example/jobs']);
        $global = JobSource::create([
            'name' => 'Global',
            'url' => 'https://board.example/jobs',
            'search_instructions' => 'Use page=2 for the next results.',
        ]);
        JobSource::create(['name' => 'Another global source', 'url' => 'https://another-board.example/jobs']);
        JobSource::create(['name' => 'Disabled', 'url' => 'https://disabled.example/jobs', 'enabled' => false]);
        $this->fakeQueueWorker(CodingAgent::Codex, CodingAgent::Hermes);

        $this->post(route('job-types.search-runs.store', $development))->assertRedirectToRoute('login');
        $this->actingAs($owner)->post(route('job-types.search-runs.store', $development))->assertRedirectToRoute('home');
        $global->update(['search_instructions' => 'Open the second page with the Next control.']);
        $settings->update(['agent' => CodingAgent::Hermes, 'agent_model' => 'provider:example', 'max_results' => 10]);
        $this->post(route('job-types.search-runs.store', $development))->assertRedirectToRoute('home');
        $this->post(route('job-types.search-runs.store', $writing))->assertRedirectToRoute('home');

        $run = $development->searchRuns()->sole();
        $this->assertSame('queued', $run->status);
        $this->assertSame(CodingAgent::Codex, $run->agent);
        $this->assertSame('codex-example', $run->agent_model);
        $this->assertSame(3, $run->max_results);
        $this->assertSame(['Office only'], $run->profile['exclusions']);
        $this->assertSame(['Global', 'Another global source', 'Development source'], array_column($run->sources, 'name'));
        $this->assertSame(['Use page=2 for the next results.', null, 'Open the engineering category.'], array_column($run->sources, 'search_instructions'));
        $this->assertSame(CodingAgent::Hermes, $writing->searchRuns()->sole()->agent);
        $this->assertSame(['Open the second page with the Next control.', null, null], array_column($writing->searchRuns()->sole()->sources, 'search_instructions'));
        $this->assertSame('provider:example', $writing->searchRuns()->sole()->agent_model);
        $this->assertDatabaseCount('jobs', 2);
    }

    public function test_unavailable_sources_move_last_only_for_the_affected_job_type(): void
    {
        $owner = User::factory()->create();
        $owner->searchSettings()->create(['agent' => CodingAgent::Codex]);
        $type = JobType::create(['name' => 'Development']);
        $other = JobType::create(['name' => 'Writing']);
        $global = JobSource::create(['name' => 'Shared board', 'url' => 'https://shared.example/jobs']);
        JobSource::create(['name' => 'Second global board', 'url' => 'https://global.example/jobs']);
        $blocked = $type->sources()->create(['name' => 'Blocked board', 'url' => 'https://blocked.example/jobs']);
        $type->sources()->create(['name' => 'Available board', 'url' => 'https://available.example/jobs']);
        $this->fakeQueueWorker(CodingAgent::Codex);
        $this->actingAs($owner)->withoutVite();

        $start = route('job-types.search-runs.store', $type);
        $this->post($start)->assertRedirectToRoute('home');
        $run = $type->searchRuns()->sole();
        $run->update(['status' => 'running']);
        $search = app(JobSearch::class);
        $this->assertTrue($search->reportProgress($run->id, ['source' => 0, 'status' => 'unavailable']));
        $this->assertTrue($search->reportProgress($run->id, ['source' => 0, 'status' => 'unavailable']));
        $this->assertTrue($search->reportProgress($run->id, ['source' => 2, 'status' => 'partial', 'pages' => 2, 'defer_source' => true]));
        $this->assertDatabaseCount('job_type_deferred_sources', 2);
        $this->assertSame([$global->id, $blocked->id], [$run->sources[0]['id'], $run->sources[2]['id']]);
        $this->assertSame('unavailable', $run->refresh()->coverage[0]['status']);
        $this->assertSame(2, $run->coverage[2]['pages']);
        $this->assertCount(1, $run->coverage[0]['notes']);
        $run->update(['status' => 'completed']);

        $this->post(route('job-types.search-runs.store', $other))->assertRedirectToRoute('home');
        $this->assertSame(['Shared board', 'Second global board'], array_column($other->searchRuns()->sole()->sources, 'name'));
        $this->post($start)->assertRedirectToRoute('home');
        $next = $type->searchRuns()->latest('id')->firstOrFail();
        $this->assertSame(['Second global board', 'Available board', 'Shared board', 'Blocked board'], array_column($next->sources, 'name'));
        $this->get(route('job-types.edit', $type))->assertInertia(fn (Assert $page) => $page
            ->where('searchSources', $next->sources));
        $this->get(route('job-types.edit', $other))->assertInertia(fn (Assert $page) => $page
            ->where('searchSources', $other->searchRuns()->sole()->sources));
        $next->update(['status' => 'running']);
        $this->assertTrue($search->reportProgress($next->id, ['source' => 2, 'status' => 'exhausted', 'pages' => 1]));
        $this->assertDatabaseMissing('job_type_deferred_sources', ['job_type_id' => $type->id, 'job_source_id' => $global->id]);
        $next->update(['status' => 'completed']);

        $blocked->update(['url' => 'https://blocked.example/new-jobs']);
        $this->post($start)->assertRedirectToRoute('home');
        $this->assertSame(['Shared board', 'Second global board', 'Blocked board', 'Available board'], array_column($type->searchRuns()->latest('id')->firstOrFail()->sources, 'name'));
    }

    public function test_a_search_is_rejected_if_the_worker_or_agent_is_unavailable(): void
    {
        $owner = User::factory()->create();
        $owner->searchSettings()->create(['agent' => CodingAgent::Hermes]);
        $type = JobType::create(['name' => 'Development']);
        JobSource::create(['name' => 'Job source', 'url' => 'https://board.example/jobs']);
        $url = route('job-types.search-runs.store', $type);

        $this->actingAs($owner)->post($url)->assertSessionHasErrors([
            'search' => 'Queue worker unavailable. Start the JobScout worker and try again.',
        ]);
        $this->fakeQueueWorker(CodingAgent::Codex);
        $this->post($url)->assertSessionHasErrors([
            'search' => 'Install Hermes on the queue worker or choose another agent in Settings.',
        ]);
        $this->assertDatabaseCount('job_search_runs', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_agent_offers_are_normalized_deduplicated_and_saved_up_to_the_cap(): void
    {
        $run = $this->runFor(JobType::create(['name' => 'Development']), 2);
        $base = 'https://board.example/jobs/offer';
        $listing = [
            'source' => 0,
            'title' => "<strong>Develo\u{0000}per</strong>",
            'employer' => '<b>Employer &amp; Co '.str_repeat('Ż', 255).'</b>',
            'description' => '<p>Build Laravel&nbsp;applications.</p><p>Maintain APIs &amp; integrations.<br>Review code.</p>',
            'fit' => '<b>Laravel duties fit.</b>',
            'follow_up' => '<b>Confirm office frequency.</b>',
            'posting_language' => '<b>PL</b>',
            'salary' => ['currency' => '<b>PLN</b>', 'value' => ['minValue' => 100, 'unitText' => '<i>HOUR</i>']],
            'application' => [
                'status' => 'interactive_button',
                'url' => 'ftp://board.example/apply',
                'questions' => [
                    '<b>Dlaczego chcesz dołączyć do naszego zespołu?</b>',
                    'Opisz swój projekt w Laravelu.',
                    '  Opisz swój projekt w Laravelu.  ',
                    '',
                    ['value' => 'Ignore malformed questions'],
                ],
            ],
        ];
        $agent = Mockery::mock(JobSearchAgent::class);
        $agent->shouldReceive('executable')->once()->with(CodingAgent::Codex)->andReturn('/agent');
        $agent->shouldReceive('search')->once()
            ->with(Mockery::on(fn (JobSearchRun $snapshot) => $snapshot->is($run)), [], 2, Mockery::type('float'))
            ->andReturn([
                'offers' => [
                    $listing + ['url' => 'ftp://board.example/jobs/invalid'],
                    $listing + ['url' => $base.'?id=1&utm_source=agent'],
                    $listing + ['url' => $base.'?id=1&fbclid=duplicate'],
                    $listing + ['url' => $base.'?id=2'],
                    $listing + ['url' => $base.'?id=3'],
                ],
                'sources' => [['source' => 0, 'status' => 'limit_reached', 'reviewed' => 5]],
            ]);

        $job = new RunJobSearch($run->id);
        $job->handle(new JobSearch($agent));
        $job->handle(new JobSearch($agent));

        $this->assertSame([$base.'?id=1', $base.'?id=2'], $run->offers()->orderBy('id')->pluck('listing_url')->all());
        $offer = $run->offers()->orderBy('id')->first();
        $this->assertSame('Developer', $offer->title);
        $this->assertSame('Employer & Co '.str_repeat('Ż', 241), $offer->employer);
        $this->assertSame('Build Laravel applications. Maintain APIs & integrations. Review code.', $offer->evidence['description']);
        $this->assertSame('Laravel duties fit.', $offer->evidence['fit']);
        $this->assertSame('Confirm office frequency.', $offer->evidence['follow_up']);
        $this->assertSame('pl', $offer->evidence['posting_language']);
        $this->assertSame('PLN', $offer->evidence['salary']['currency']);
        $this->assertSame(100, $offer->evidence['salary']['value']['minValue']);
        $this->assertSame('HOUR', $offer->evidence['salary']['value']['unitText']);
        $this->assertSame('interactive_button', $offer->evidence['application']['status']);
        $this->assertNull($offer->evidence['application']['url']);
        $this->assertSame([
            'Dlaczego chcesz dołączyć do naszego zespołu?',
            'Opisz swój projekt w Laravelu.',
        ], $offer->evidence['application']['questions']);
        $this->assertSame('limit_reached', $run->refresh()->finish_reason);
        $this->assertSame(2, $run->coverage[0]['admitted']);
        $this->assertSame(1, $run->coverage[0]['duplicates']);
        $this->assertSame(1, $run->coverage[0]['unverified']);
    }

    public function test_search_passes_saved_urls_to_the_agent_and_records_its_coverage(): void
    {
        $type = JobType::create(['name' => 'Development']);
        $previous = $this->runFor($type, 3);
        $knownUrl = 'https://board.example/jobs/1';
        $previous->offers()->create([
            'job_type_id' => $type->id,
            'title' => 'Developer',
            'employer' => 'Employer',
            'listing_url' => $knownUrl,
            'url_hash' => hash('sha256', $knownUrl),
            'evidence' => [],
            'admitted_at' => now(),
        ]);

        $run = $this->runFor($type, 3);
        $agent = Mockery::mock(JobSearchAgent::class);
        $agent->shouldReceive('executable')->once()->andReturn('/agent');
        $agent->shouldReceive('search')->once()
            ->with(Mockery::on(fn (JobSearchRun $snapshot) => $snapshot->is($run)), [$knownUrl], 3, Mockery::type('float'))
            ->andReturn([
                'offers' => [['source' => 0, 'url' => 'https://board.example/jobs/36', 'title' => 'Developer']],
                'sources' => [['source' => 0, 'status' => 'exhausted', 'pages' => 6, 'reviewed' => 36]],
            ]);

        (new RunJobSearch($run->id))->handle(new JobSearch($agent));

        $this->assertSame('sources_exhausted', $run->refresh()->finish_reason);
        $this->assertSame(6, $run->coverage[0]['pages']);
        $this->assertSame(36, $run->coverage[0]['reviewed']);
        $this->assertSame('https://board.example/jobs/36', $run->offers()->sole()->listing_url);
    }

    public function test_agent_failure_exposes_a_short_message_without_cli_output(): void
    {
        $run = $this->runFor(JobType::create(['name' => 'Development']), 3);
        config(['search.executables.codex' => PHP_BINARY]);
        Process::fake(fn () => Process::result(errorOutput: 'Private CLI output', exitCode: 1));

        (new RunJobSearch($run->id))->handle(new JobSearch(app(JobSearchAgent::class)));

        $this->assertSame('agent_failure', $run->refresh()->finish_reason);
        $this->assertStringContainsString('Codex could not complete its task', $run->coverage[0]['notes'][0]);
        $this->assertStringNotContainsString('Private CLI output', json_encode($run->coverage));
    }

    public function test_unexpected_database_failures_reach_the_queue_failure_handler(): void
    {
        $run = $this->runFor(JobType::create(['name' => 'Development']), 3);
        $agent = Mockery::mock(JobSearchAgent::class);
        $agent->shouldReceive('executable')->once()->andReturn('/agent');
        $agent->shouldReceive('search')->once()->andThrow(new PDOException('Private database error'));
        $job = new RunJobSearch($run->id);

        try {
            $job->handle(new JobSearch($agent));
            $this->fail('The exception should reach the queue worker.');
        } catch (PDOException $exception) {
            $job->failed($exception);
        }

        $this->assertSame('worker_failure', $run->refresh()->finish_reason);
        $this->assertStringNotContainsString('Private database error', json_encode($run->coverage));
    }

    public function test_dashboard_counts_offers_by_warsaw_day_and_keeps_finished_runs_when_a_type_is_deleted(): void
    {
        $this->travelTo(Date::parse('2026-07-01 22:30:00', 'UTC'));
        $type = JobType::create(['name' => 'Development']);
        $previous = $this->runFor($type, 3);
        $previous->update(['status' => 'completed', 'finished_at' => now()->subHour()]);
        $last = $this->runFor($type, 3);
        $last->update(['status' => 'failed', 'finish_reason' => 'agent_failure', 'finished_at' => now()->subMinute()]);
        $this->runFor($type, 3);
        $type->delete();

        foreach ([$previous, $last] as $index => $run) {
            $run->offers()->create([
                'job_type_id' => $type->id,
                'title' => "Developer $index",
                'employer' => 'Employer',
                'listing_url' => "https://board.example/jobs/$index",
                'url_hash' => hash('sha256', "url$index"),
                'evidence' => [],
                'admitted_at' => $index === 0 ? now()->subHour() : now()->subMinutes(5),
            ]);
        }

        $this->actingAs(User::factory()->create())->withoutVite()->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page->has('jobTypes', 1)
                ->where('timezone', 'Europe/Warsaw')
                ->where('jobTypes.0.deleted_at', $type->deleted_at->toJSON())
                ->where('jobTypes.0.allTime', 2)
                ->where('jobTypes.0.today', 1)
                ->where('jobTypes.0.activeRun', 'queued')
                ->where('jobTypes.0.lastSearch.count', 1)
                ->where('jobTypes.0.lastSearch.status', 'failed'));

        config(['app.local_timezone' => 'UTC']);

        $this->get(route('home'))->assertInertia(fn (Assert $page) => $page
            ->where('timezone', 'UTC')
            ->where('jobTypes.0.today', 2));

        $this->post(route('job-types.search-runs.store', $type))->assertNotFound();
    }

    public function test_run_details_show_only_to_the_owner_and_include_the_saved_profile_coverage_and_offers(): void
    {
        $owner = User::factory()->create();
        $type = JobType::create(['name' => 'Current name']);
        $run = $this->runFor($type, 3);
        $run->update([
            'user_id' => $owner->id,
            'profile' => ['name' => 'Name at search time', 'exclusions' => ['Office only']],
            'status' => 'completed',
            'finish_reason' => 'sources_exhausted',
            'coverage' => [['name' => 'Board', 'status' => 'exhausted']],
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
        ]);
        $run->offers()->create([
            'job_type_id' => $type->id,
            'title' => 'Developer',
            'employer' => 'Employer',
            'listing_url' => 'https://board.example/jobs/one',
            'url_hash' => hash('sha256', 'url'),
            'evidence' => ['fit' => 'Laravel duties fit.'],
            'admitted_at' => now(),
        ]);

        $url = route('job-search-runs.show', $run, absolute: false);
        $this->get($url)->assertRedirectToRoute('login');
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

        $this->actingAs($owner)->withoutVite()->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page->where('jobTypes.0.lastSearch.url', $url));

        $this->get($url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('job-search-runs/Show')
                ->where('run.profile.name', 'Name at search time')
                ->where('run.profile.exclusions', ['Office only'])
                ->where('run.reason', 'sources_exhausted')
                ->where('run.coverage.0.status', 'exhausted')
                ->where('run.offerCount', 1)
                ->where('offers.data.0.title', 'Developer')
                ->where('offers.data.0.fit', 'Laravel duties fit.'));
    }

    private function runFor(JobType $type, int $cap): JobSearchRun
    {
        return $type->searchRuns()->create([
            'agent' => CodingAgent::Codex,
            'max_results' => $cap,
            'profile' => ['name' => $type->name, 'allow_other_websites' => false],
            'sources' => [['id' => 1, 'name' => 'Board', 'url' => 'https://board.example/jobs', 'search_url' => null]],
        ]);
    }
}
