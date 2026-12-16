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
use App\Services\JobSearch\PublicJobWeb;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\TestCase;

class JobSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_job_is_enqueued_for_each_type_and_the_run_snapshots_its_configuration(): void
    {
        $owner = User::factory()->create();
        $settings = $owner->searchSettings()->create(['agent' => CodingAgent::Codex, 'max_results' => 3]);
        $development = JobType::create(['name' => 'Development', 'exclusions' => ['Office only']]);
        $writing = JobType::create(['name' => 'Technical writing']);
        JobSource::create(['name' => 'Global', 'url' => 'https://board.example/jobs']);
        JobSource::create(['name' => 'Disabled', 'url' => 'https://disabled.example/jobs', 'enabled' => false]);
        $development->sources()->create(['name' => 'Development source', 'url' => 'https://dev.example/jobs']);
        $writing->sources()->create(['name' => 'Writing source', 'url' => 'https://writing.example/jobs']);

        $this->post(route('job-types.search-runs.store', $development))->assertRedirectToRoute('login');
        $this->actingAs($owner)->post(route('job-types.search-runs.store', $development))->assertRedirectToRoute('home');
        $settings->update(['agent' => CodingAgent::Hermes, 'max_results' => 10]);
        $this->post(route('job-types.search-runs.store', $development))->assertRedirectToRoute('home');
        $this->post(route('job-types.search-runs.store', $writing))->assertRedirectToRoute('home');

        $run = $development->searchRuns()->sole();
        $this->assertSame('queued', $run->status);
        $this->assertSame(CodingAgent::Codex, $run->agent);
        $this->assertSame(3, $run->max_results);
        $this->assertSame(['Office only'], $run->profile['exclusions']);
        $this->assertSame(['Development source', 'Global'], array_column($run->sources, 'name'));
        $this->assertSame(CodingAgent::Hermes, $writing->searchRuns()->sole()->agent);
        $this->assertDatabaseCount('jobs', 2);
    }

    public function test_a_verified_batch_stops_at_the_cap_and_does_not_count_duplicates_or_expired_offers(): void
    {
        $type = JobType::create(['name' => 'Development']);
        $run = $this->runFor($type, 2);
        $base = 'https://board.example/jobs/';
        $links = ['one', 'duplicate', 'expired', 'two', 'overflow'];
        $web = Mockery::mock(PublicJobWeb::class)->makePartial();
        $web->shouldReceive('get')->with($run->sources[0]['url'], ['board.example'], Mockery::type('float'))
            ->once()->andReturn($this->page($run->sources[0]['url'], [
                '@type' => 'ItemList',
                'itemListElement' => array_map(fn ($slug) => ['url' => $base.$slug], $links),
            ]));
        foreach ($links as $slug) {
            $web->shouldReceive('get')->with($base.$slug, ['board.example'], Mockery::type('float'))->once()
                ->andReturn($this->page($base.$slug, [
                    '@type' => 'JobPosting',
                    'title' => 'Developer '.$slug,
                    'description' => 'Build Laravel applications '.$slug,
                    'hiringOrganization' => ['name' => 'Employer'],
                    'validThrough' => $slug === 'expired' ? now()->subDay()->toDateString() : now()->addDay()->toDateString(),
                ], $slug === 'duplicate' ? $base.'one' : null));
        }

        $agent = Mockery::mock(JobSearchAgent::class);
        $agent->shouldReceive('executable')->once()->with(CodingAgent::Codex)->andReturn('/agent');
        $agent->shouldReceive('assess')->once()
            ->with(CodingAgent::Codex, $run->profile, Mockery::on(fn ($listings) => count($listings) === 4), Mockery::type('float'))
            ->andReturn(array_fill(0, 4, ['result' => 'match', 'reason' => 'Laravel duties fit.']));

        $job = new RunJobSearch($run->id);
        $job->handle(new JobSearch($web, $agent));
        $job->handle(new JobSearch($web, $agent));

        $this->assertSame(['Developer one', 'Developer two'], $run->offers()->orderBy('id')->pluck('title')->all());
        $this->assertSame('limit_reached', $run->refresh()->finish_reason);
        $this->assertSame(1, $run->coverage[0]['duplicates']);
        $this->assertSame(1, $run->coverage[0]['unverified']);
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
                'posting_fingerprint' => hash('sha256', "posting$index"),
                'evidence' => [],
                'admitted_at' => $index === 0 ? now()->subHour() : now()->subMinutes(5),
            ]);
        }

        $this->actingAs(User::factory()->create())->withoutVite()->get(route('home'))
            ->assertInertia(fn (Assert $page) => $page->has('jobTypes', 1)
                ->where('jobTypes.0.deleted', true)
                ->where('jobTypes.0.allTime', 2)
                ->where('jobTypes.0.today', 1)
                ->where('jobTypes.0.activeRun', 'queued')
                ->where('jobTypes.0.lastSearch.count', 1)
                ->where('jobTypes.0.lastSearch.status', 'failed'));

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
            'posting_fingerprint' => hash('sha256', 'posting'),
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

    private function page(string $url, array $data, ?string $canonical = null): array
    {
        $link = $canonical ? '<link rel="canonical" href="'.$canonical.'">' : '';

        return [
            'url' => $url,
            'status' => 200,
            'body' => '<html><head>'.$link.'<script type="application/ld+json">'.json_encode($data).'</script></head></html>',
        ];
    }
}
