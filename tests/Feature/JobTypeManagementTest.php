<?php

namespace Tests\Feature;

use App\Models\JobSource;
use App\Models\JobType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class JobTypeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_type_management_requires_authentication(): void
    {
        $type = JobType::query()->create(['name' => 'Private search']);

        $this->get(route('job-types.index'))->assertRedirectToRoute('login');
        $this->get(route('job-types.edit', $type))->assertRedirectToRoute('login');
        $this->post(route('job-types.store'))->assertRedirectToRoute('login');
        $this->patch(route('job-types.archive', $type), ['archived' => true])->assertRedirectToRoute('login');

        $this->assertNull($type->refresh()->archived_at);
    }

    public function test_the_owner_can_create_and_edit_a_type_with_its_own_sources(): void
    {
        $this->actingAs(User::factory()->create())->withoutVite();

        $this->post(route('job-types.store'), [
            'name' => 'Automation',
            'criteria' => 'Build business workflows.',
            'inclusion_examples' => 'Integration specialist',
            'exclusions' => [
                ['type' => 'custom', 'text' => 'Manual data entry'],
                ['type' => 'onsite_days', 'max_days' => 3],
            ],
            'location_rules' => 'Remote from Poland',
            'verification_notes' => 'Check the employer listing.',
            'sources' => [
                ['id' => null, 'name' => 'First board', 'url' => 'https://example.test/jobs', 'enabled' => true],
                ['id' => null, 'name' => 'Second board', 'url' => 'https://another.test/jobs', 'enabled' => false],
            ],
        ])->assertRedirectToRoute('job-types.index');

        $type = JobType::query()->sole();
        $first = $type->sources()->where('name', 'First board')->sole();

        $this->assertFalse($type->allow_other_websites);
        $this->get(route('job-types.edit', $type))->assertInertia(fn (Assert $page) => $page
            ->component('job-types/Form')
            ->where('jobType.criteria', 'Build business workflows.')
            ->where('jobType.inclusion_examples', 'Integration specialist')
            ->where('jobType.exclusions', [
                ['type' => 'custom', 'text' => 'Manual data entry'],
                ['type' => 'onsite_days', 'max_days' => 3],
            ])
            ->where('jobType.location_rules', 'Remote from Poland')
            ->where('jobType.verification_notes', 'Check the employer listing.')
            ->has('jobType.sources', 2));

        $this->put(route('job-types.update', $type), [
            'name' => 'Workflow automation',
            'allow_other_websites' => true,
            'exclusions' => [['type' => 'onsite_days', 'max_days' => 3, 'text' => 'Unused description']],
            'sources' => [
                ['id' => $first->id, 'name' => 'Renamed board', 'url' => 'https://example.test/careers', 'enabled' => false],
            ],
        ])->assertRedirectToRoute('job-types.index');

        $type->refresh();
        $this->assertSame('Workflow automation', $type->name);
        $this->assertTrue($type->allow_other_websites);
        $this->assertSame('Build business workflows.', $type->criteria);
        $this->assertSame([['type' => 'onsite_days', 'max_days' => 3]], $type->exclusions);
        $this->assertSame($first->id, $type->sources()->sole()->id);
        $this->assertSame('Renamed board', $first->refresh()->name);
        $this->assertFalse($first->enabled);

        $this->put(route('job-types.update', $type), [
            'name' => $type->name,
            'exclusions' => [],
            'sources' => [],
        ])->assertRedirectToRoute('job-types.index');

        $this->assertDatabaseCount('job_sources', 0);
        $this->assertSame([], $type->refresh()->exclusions);
    }

    public function test_a_name_is_enough_to_create_a_job_type(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('job-types.store'), ['name' => 'Technical writing'])
            ->assertRedirectToRoute('job-types.index');

        $type = JobType::query()->sole();
        $this->assertSame('Technical writing', $type->name);
        $this->assertNull($type->criteria);
        $this->assertFalse($type->allow_other_websites);
        $this->assertSame(0, $type->sources()->count());
    }

    public function test_exclusions_require_a_description_or_a_valid_weekly_on_site_limit(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from(route('job-types.create'))->post(route('job-types.store'), [
            'name' => 'Engineering',
            'exclusions' => [
                ['type' => 'custom', 'text' => ''],
                ['type' => 'onsite_days', 'max_days' => 8],
                ['type' => 'onsite_days', 'max_days' => '3'],
                ['type' => 'unknown'],
            ],
        ])->assertSessionHasErrors(['exclusions.0.text', 'exclusions.1.max_days', 'exclusions.2.max_days', 'exclusions.3.type']);

        $this->assertDatabaseCount('job_types', 0);
    }

    public function test_source_updates_cannot_modify_another_types_sources(): void
    {
        $this->actingAs(User::factory()->create());
        $first = JobType::query()->create(['name' => 'First']);
        $second = JobType::query()->create(['name' => 'Second']);
        $source = $second->sources()->create(['name' => 'Other source', 'url' => 'https://example.test/other', 'enabled' => true]);

        $this->from(route('job-types.edit', $first))
            ->put(route('job-types.update', $first), [
                'name' => 'Attempted change',
                'sources' => [
                    ['id' => $source->id, 'name' => 'Invalid', 'url' => 'ftp://example.test/files', 'enabled' => true],
                ],
            ])->assertSessionHasErrors(['sources.0.id', 'sources.0.url']);

        $this->assertSame('First', $first->refresh()->name);
        $this->assertSame('Other source', $source->refresh()->name);
    }

    public function test_the_form_shows_only_enabled_inherited_global_sites(): void
    {
        $this->actingAs(User::factory()->create())->withoutVite();
        $type = JobType::query()->create(['name' => 'Types with sources']);
        JobSource::query()->create(['name' => 'Global enabled', 'url' => 'https://global.test/jobs', 'enabled' => true]);
        JobSource::query()->create(['name' => 'Global disabled', 'url' => 'https://disabled.test/jobs', 'enabled' => false]);
        $type->sources()->create(['name' => 'Only this type', 'url' => 'https://scoped.test/jobs', 'enabled' => true]);

        $this->get(route('job-types.create'))->assertInertia(fn (Assert $page) => $page
            ->component('job-types/Form')
            ->where('jobType', null)
            ->has('globalSources', 1)
            ->where('globalSources.0.name', 'Global enabled'));
    }

    public function test_the_owner_can_reorder_archive_and_restore_types(): void
    {
        $this->actingAs(User::factory()->create())->withoutVite();
        $first = JobType::query()->create(['name' => 'First']);
        $second = JobType::query()->create(['name' => 'Second']);
        $second->sources()->create(['name' => 'Source', 'url' => 'https://example.test/jobs', 'enabled' => true]);

        $this->patch(route('job-types.move', $second), ['direction' => 'up'])->assertRedirectToRoute('job-types.index');
        $this->patch(route('job-types.move', $second), ['direction' => 'up'])->assertRedirectToRoute('job-types.index');
        $this->patch(route('job-types.archive', $second), ['archived' => true])->assertRedirectToRoute('job-types.index');

        $this->assertNotNull($second->refresh()->archived_at);
        $this->get(route('job-types.index'))->assertInertia(fn (Assert $page) => $page
            ->component('job-types/Index')
            ->where('jobTypes.0.id', $second->id)
            ->where('jobTypes.0.sources_count', 1)
            ->where('jobTypes.1.id', $first->id));

        $this->patch(route('job-types.archive', $second), ['archived' => false])->assertRedirectToRoute('job-types.index');

        $this->assertNull($second->refresh()->archived_at);
    }

    public function test_database_seeding_leaves_job_types_for_the_owner_to_define(): void
    {
        config(['seeding.test_user.enabled' => false]);

        $this->seed();

        $this->assertDatabaseCount('job_types', 0);
    }
}
