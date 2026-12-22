<?php

namespace Tests\Feature;

use App\Models\JobSource;
use App\Models\JobType;
use App\Models\User;
use App\Policies\JobTypePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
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
        $this->delete(route('job-types.destroy', $type))->assertRedirectToRoute('login');
        $this->assertNotSoftDeleted($type);

        $type->delete();
        $this->patch(route('job-types.restore', $type))->assertRedirectToRoute('login');
        $this->assertSoftDeleted($type);
    }

    public function test_all_job_type_routes_enforce_the_policy(): void
    {
        $this->actingAs(User::factory()->create());
        $type = JobType::query()->create(['name' => 'Private search']);

        $this->mock(JobTypePolicy::class, function (MockInterface $policy): void {
            $policy->shouldReceive('viewAny')->once()->andReturn(false);
            $policy->shouldReceive('create')->twice()->andReturn(false);
            $policy->shouldReceive('update')->times(3)->andReturn(false);
            $policy->shouldReceive('delete')->once()->andReturn(false);
            $policy->shouldReceive('restore')->once()->andReturn(false);
        });

        $this->get(route('job-types.index'))->assertForbidden();
        $this->get(route('job-types.create'))->assertForbidden();
        $this->post(route('job-types.store'), ['name' => 'New search'])->assertForbidden();
        $this->get(route('job-types.edit', $type))->assertForbidden();
        $this->put(route('job-types.update', $type), ['name' => 'Attempted update'])->assertForbidden();
        $this->patch(route('job-types.move', $type), ['direction' => 'down'])->assertForbidden();
        $this->delete(route('job-types.destroy', $type))->assertForbidden();

        $type->refresh();
        $this->assertSame('Private search', $type->name);
        $this->assertDatabaseCount('job_types', 1);
        $this->assertNotSoftDeleted($type);

        $type->delete();
        $this->patch(route('job-types.restore', $type))->assertForbidden();
        $this->assertSoftDeleted($type);
    }

    public function test_the_owner_can_create_and_edit_a_type_with_its_own_sources(): void
    {
        $this->actingAs(User::factory()->create())->withoutVite();

        $this->post(route('job-types.store'), [
            'name' => 'Automation',
            'criteria' => "Build business workflows and API integrations.\nInclude implementation roles.",
            'exclusions' => [
                'Manual data entry',
                'Requires more than 3 on-site days per week.',
            ],
            'location_rules' => 'Remote from Poland',
            'sources' => [
                [
                    'id' => null,
                    'name' => 'First board',
                    'url' => 'https://example.test/jobs',
                    'search_instructions' => 'Use the Python filter.',
                    'enabled' => true,
                ],
                ['id' => null, 'name' => 'Second board', 'url' => 'https://another.test/jobs', 'enabled' => false],
            ],
        ])->assertRedirectToRoute('job-types.index');

        $type = JobType::query()->sole();
        $first = $type->sources()->where('name', 'First board')->sole();

        $this->assertFalse($type->allow_other_websites);
        $this->get(route('job-types.edit', $type))->assertInertia(fn (Assert $page) => $page
            ->component('job-types/Form')
            ->where('jobType.criteria', "Build business workflows and API integrations.\nInclude implementation roles.")
            ->where('jobType.exclusions', [
                'Manual data entry',
                'Requires more than 3 on-site days per week.',
            ])
            ->where('jobType.location_rules', 'Remote from Poland')
            ->missing('jobType.sort_order')
            ->missing('jobType.allTime')
            ->missing('jobType.lastSearch')
            ->has('jobType.sources', 2)
            ->where('jobType.sources.0.enabled', true)
            ->where('jobType.sources.0.search_instructions', 'Use the Python filter.')
            ->missing('jobType.sources.0.job_type_id'));

        $this->put(route('job-types.update', $type), [
            'name' => 'Workflow automation',
            'allow_other_websites' => true,
            'exclusions' => ['Requires more than 3 on-site days per week.'],
            'sources' => [
                ['id' => $first->id, 'name' => 'Renamed board', 'url' => 'https://example.test/careers', 'enabled' => false],
            ],
        ])->assertRedirectToRoute('job-types.index');

        $type->refresh();
        $this->assertSame('Workflow automation', $type->name);
        $this->assertTrue($type->allow_other_websites);
        $this->assertSame("Build business workflows and API integrations.\nInclude implementation roles.", $type->criteria);
        $this->assertSame(['Requires more than 3 on-site days per week.'], $type->exclusions);
        $this->assertSame($first->id, $type->sources()->sole()->id);
        $this->assertSame('Renamed board', $first->refresh()->name);
        $this->assertSame('Use the Python filter.', $first->search_instructions);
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

    public function test_the_owner_can_update_the_search_description(): void
    {
        $this->actingAs(User::factory()->create())->withoutVite();
        $type = JobType::query()->create(['name' => 'Integrations', 'criteria' => 'API development.']);
        $description = "Find roles building API integrations.\nInclude implementation specialists.";

        $this->put(route('job-types.update', $type), [
            'name' => 'Integrations',
            'criteria' => $description,
        ])->assertRedirectToRoute('job-types.index');

        $this->get(route('job-types.edit', $type))->assertInertia(fn (Assert $page) => $page
            ->component('job-types/Form')
            ->where('jobType.criteria', $description));
    }

    public function test_exclusions_require_non_blank_text_rules(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from(route('job-types.create'))->post(route('job-types.store'), [
            'name' => 'Engineering',
            'exclusions' => [
                ' ',
                ['type' => 'custom', 'text' => 'Manual data entry'],
            ],
        ])->assertSessionHasErrors(['exclusions.0', 'exclusions.1']);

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
            ->has('searchSources', 1)
            ->where('searchSources.0.name', 'Global enabled'));
    }

    public function test_the_owner_can_delete_and_restore_a_type_with_its_sources(): void
    {
        $this->actingAs(User::factory()->create())->withoutVite();
        $first = JobType::query()->create(['name' => 'First']);
        $second = JobType::query()->create(['name' => 'Second']);
        $third = JobType::query()->create(['name' => 'Third']);
        $source = $second->sources()->create(['name' => 'Source', 'url' => 'https://example.test/jobs', 'enabled' => true]);

        $this->delete(route('job-types.destroy', $second))->assertRedirectToRoute('job-types.index');

        $this->assertSoftDeleted($second);
        $this->assertNull(JobType::query()->find($second->id));
        $this->get(route('job-types.edit', $second))->assertNotFound();
        $this->patch(route('job-types.move', $second), ['direction' => 'up'])->assertNotFound();

        $this->patch(route('job-types.move', $third), ['direction' => 'up'])->assertRedirectToRoute('job-types.index');
        $this->get(route('job-types.index'))->assertInertia(fn (Assert $page) => $page
            ->component('job-types/Index')
            ->where('jobTypes.0.id', $third->id)
            ->where('jobTypes.1.id', $first->id)
            ->where('jobTypes.2.id', $second->id)
            ->where('jobTypes.2.sources_count', 1)
            ->where('jobTypes.2.deleted_at', $second->refresh()->deleted_at->toJSON()));

        $this->patch(route('job-types.restore', $second))->assertRedirectToRoute('job-types.index');

        $this->assertNotSoftDeleted($second);
        $this->assertSame($source->id, $second->sources()->sole()->id);
        $this->assertSame([$third->id, $second->id, $first->id], JobType::query()->inDisplayOrder()->pluck('id')->all());
    }

    public function test_invalid_move_requests_leave_the_type_untouched(): void
    {
        $this->actingAs(User::factory()->create());
        $type = JobType::query()->create(['name' => 'First']);
        JobType::query()->create(['name' => 'Second']);

        $this->from(route('job-types.index'))
            ->patch(route('job-types.move', $type), ['direction' => 'sideways'])
            ->assertSessionHasErrors('direction');
        $this->assertNull($type->refresh()->sort_order);
    }

    public function test_database_seeding_leaves_job_types_for_the_owner_to_define(): void
    {
        config(['seeding.test_user.enabled' => false]);

        $this->seed();

        $this->assertDatabaseCount('job_types', 0);
    }
}
