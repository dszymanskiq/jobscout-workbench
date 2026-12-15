<?php

namespace Tests\Feature;

use App\Models\JobSource;
use App\Models\JobType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class JobSiteManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_site_management_requires_authentication(): void
    {
        $site = JobSource::query()->create(['name' => 'Site A', 'url' => 'https://a.example.test/jobs']);

        $this->get(route('job-sites.index'))->assertRedirectToRoute('login');
        $this->get(route('job-sites.create'))->assertRedirectToRoute('login');
        $this->post(route('job-sites.store'))->assertRedirectToRoute('login');
        $this->get(route('job-sites.edit', $site))->assertRedirectToRoute('login');
        $this->put(route('job-sites.update', $site))->assertRedirectToRoute('login');
    }

    public function test_enabled_global_sites_are_inherited_and_additional_sites_stay_scoped(): void
    {
        $this->actingAs(User::factory()->create())->withoutVite();
        $first = JobType::query()->create(['name' => 'Backend']);
        $second = JobType::query()->create(['name' => 'Product']);
        $additional = $first->sources()->create(['name' => 'Site C', 'url' => 'https://c.example.test/jobs']);

        $this->post(route('job-sites.store'), [
            'name' => 'Site A',
            'url' => 'https://a.example.test/jobs',
            'search_url' => 'https://a.example.test/search?remote=1',
            'enabled' => true,
            'job_type_id' => $first->id,
        ])->assertRedirectToRoute('job-sites.index');
        $this->post(route('job-sites.store'), [
            'name' => 'Site B',
            'url' => 'https://b.example.test/jobs',
            'enabled' => true,
        ])->assertRedirectToRoute('job-sites.index');

        $site = JobSource::query()->global()->where('name', 'Site A')->sole();

        $this->get(route('job-sites.index'))->assertInertia(fn (Assert $page) => $page
            ->component('job-sites/Index')
            ->has('jobSites', 2)
            ->where('jobSites.0.name', 'Site A')
            ->where('jobSites.0.search_url', 'https://a.example.test/search?remote=1')
            ->where('jobSites.1.name', 'Site B'));
        $this->get(route('job-sites.edit', $site))->assertInertia(fn (Assert $page) => $page
            ->component('job-sites/Form')
            ->where('jobSite.enabled', true)
            ->where('jobSite.search_url', 'https://a.example.test/search?remote=1'));

        $this->get(route('job-types.edit', $first))->assertInertia(fn (Assert $page) => $page
            ->has('globalSources', 2)
            ->where('globalSources.0.name', 'Site A')
            ->where('globalSources.1.name', 'Site B')
            ->has('jobType.sources', 1)
            ->where('jobType.sources.0.id', $additional->id));
        $this->get(route('job-types.edit', $second))->assertInertia(fn (Assert $page) => $page
            ->has('globalSources', 2)
            ->where('globalSources.0.name', 'Site A')
            ->where('globalSources.1.name', 'Site B')
            ->has('jobType.sources', 0));

        $this->put(route('job-sites.update', $site), [
            'name' => 'Updated Site A',
            'url' => 'https://a.example.test/careers',
            'search_url' => '',
            'enabled' => false,
        ])->assertRedirectToRoute('job-sites.index');

        $this->assertDatabaseHas('job_sources', [
            'id' => $site->id,
            'job_type_id' => null,
            'name' => 'Updated Site A',
            'url' => 'https://a.example.test/careers',
            'search_url' => null,
            'enabled' => false,
        ]);
        $this->get(route('job-types.edit', $first))->assertInertia(fn (Assert $page) => $page
            ->has('globalSources', 1)
            ->where('globalSources.0.name', 'Site B')
            ->where('jobType.sources.0.id', $additional->id));
    }

    public function test_global_job_site_routes_cannot_edit_or_update_additional_sites(): void
    {
        $this->actingAs(User::factory()->create());
        $type = JobType::query()->create(['name' => 'Backend']);
        $site = $type->sources()->create(['name' => 'Site C', 'url' => 'https://c.example.test/jobs']);

        $this->get(route('job-sites.edit', $site))->assertForbidden();
        $this->put(route('job-sites.update', $site), [
            'name' => 'Changed Site C',
            'url' => 'https://example.test/jobs',
            'enabled' => false,
        ])->assertForbidden();

        $this->assertSame('Site C', $site->refresh()->name);
    }

    public function test_job_sites_require_a_name_valid_web_urls_and_an_enabled_state(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from(route('job-sites.create'))->post(route('job-sites.store'), [
            'name' => '',
            'url' => 'ftp://example.test/jobs',
            'search_url' => 'file:///jobs',
        ])->assertSessionHasErrors(['name', 'url', 'search_url', 'enabled']);

        $this->assertDatabaseCount('job_sources', 0);
    }
}
