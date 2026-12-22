<?php

namespace Tests\Feature;

use App\Models\JobSource;
use App\Models\JobType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class JobSourceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_source_management_requires_authentication(): void
    {
        $source = JobSource::query()->create(['name' => 'Source A', 'url' => 'https://a.example.test/jobs']);

        $this->get(route('job-sources.index'))->assertRedirectToRoute('login');
        $this->get(route('job-sources.create'))->assertRedirectToRoute('login');
        $this->post(route('job-sources.store'))->assertRedirectToRoute('login');
        $this->get(route('job-sources.edit', $source))->assertRedirectToRoute('login');
        $this->put(route('job-sources.update', $source))->assertRedirectToRoute('login');
    }

    public function test_enabled_global_sites_are_inherited_and_additional_sites_stay_scoped(): void
    {
        $this->actingAs(User::factory()->create())->withoutVite();
        $first = JobType::query()->create(['name' => 'Backend']);
        $second = JobType::query()->create(['name' => 'Product']);
        $additional = $first->sources()->create(['name' => 'Source C', 'url' => 'https://c.example.test/jobs']);

        $this->post(route('job-sources.store'), [
            'name' => 'Source A',
            'url' => 'https://a.example.test/jobs',
            'search_url' => 'https://a.example.test/search?remote=1',
            'search_instructions' => "Keep the remote filter.\nUse pn=2 for the next page.",
            'enabled' => true,
            'job_type_id' => $first->id,
        ])->assertRedirectToRoute('job-sources.index');
        $this->post(route('job-sources.store'), [
            'name' => 'Source B',
            'url' => 'https://b.example.test/jobs',
            'enabled' => true,
        ])->assertRedirectToRoute('job-sources.index');

        $source = JobSource::query()->global()->where('name', 'Source A')->sole();

        $this->get(route('job-sources.index'))->assertInertia(fn (Assert $page) => $page
            ->component('job-sources/Index')
            ->has('jobSources', 2)
            ->where('jobSources.0.name', 'Source A')
            ->where('jobSources.0.search_url', 'https://a.example.test/search?remote=1')
            ->where('jobSources.1.name', 'Source B'));
        $this->get(route('job-sources.edit', $source))->assertInertia(fn (Assert $page) => $page
            ->component('job-sources/Form')
            ->where('jobSource.enabled', true)
            ->where('jobSource.search_instructions', "Keep the remote filter.\nUse pn=2 for the next page.")
            ->where('jobSource.search_url', 'https://a.example.test/search?remote=1'));

        $this->get(route('job-types.edit', $first))->assertInertia(fn (Assert $page) => $page
            ->has('searchSources', 3)
            ->where('searchSources.0.name', 'Source A')
            ->where('searchSources.0.search_url', 'https://a.example.test/search?remote=1')
            ->where('searchSources.1.name', 'Source B')
            ->where('searchSources.2.id', $additional->id)
            ->has('jobType.sources', 1)
            ->where('jobType.sources.0.id', $additional->id));
        $this->get(route('job-types.edit', $second))->assertInertia(fn (Assert $page) => $page
            ->has('searchSources', 2)
            ->where('searchSources.0.name', 'Source A')
            ->where('searchSources.1.name', 'Source B')
            ->has('jobType.sources', 0));

        $this->put(route('job-sources.update', $source), [
            'name' => 'Updated Source A',
            'url' => 'https://a.example.test/careers',
            'search_url' => '',
            'search_instructions' => '',
            'enabled' => false,
        ])->assertRedirectToRoute('job-sources.index');

        $this->assertDatabaseHas('job_sources', [
            'id' => $source->id,
            'job_type_id' => null,
            'name' => 'Updated Source A',
            'url' => 'https://a.example.test/careers',
            'search_url' => null,
            'search_instructions' => null,
            'enabled' => false,
        ]);
        $this->get(route('job-types.edit', $first))->assertInertia(fn (Assert $page) => $page
            ->has('searchSources', 2)
            ->where('searchSources.0.name', 'Source B')
            ->where('searchSources.1.id', $additional->id)
            ->where('jobType.sources.0.id', $additional->id));
    }

    public function test_global_job_source_routes_cannot_edit_or_update_additional_sites(): void
    {
        $this->actingAs(User::factory()->create());
        $type = JobType::query()->create(['name' => 'Backend']);
        $source = $type->sources()->create(['name' => 'Source C', 'url' => 'https://c.example.test/jobs']);

        $this->get(route('job-sources.edit', $source))->assertForbidden();
        $this->put(route('job-sources.update', $source), [
            'name' => 'Changed Source C',
            'url' => 'https://example.test/jobs',
            'enabled' => false,
        ])->assertForbidden();

        $this->assertSame('Source C', $source->refresh()->name);
    }

    public function test_job_sources_require_a_name_valid_web_urls_and_an_enabled_state(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from(route('job-sources.create'))->post(route('job-sources.store'), [
            'name' => '',
            'url' => 'ftp://example.test/jobs',
            'search_url' => 'file:///jobs',
            'search_instructions' => str_repeat('a', 2001),
        ])->assertSessionHasErrors(['name', 'url', 'search_url', 'search_instructions', 'enabled']);

        $this->assertDatabaseCount('job_sources', 0);
    }
}
