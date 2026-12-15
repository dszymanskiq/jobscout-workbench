<?php

namespace Tests\Feature;

use App\Enums\JobTypeKind;
use App\Models\JobSource;
use App\Models\JobType;
use App\Models\User;
use Database\Seeders\JobTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class JobTypeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_type_management_requires_authentication(): void
    {
        $type = JobType::query()->create(['name' => 'Private search', 'kind' => JobTypeKind::Vacancy]);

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
            'kind' => 'vacancy',
            'criteria' => 'Build business workflows.',
            'inclusion_examples' => 'Integration specialist',
            'exclusion_examples' => 'Manual data entry',
            'location_rules' => 'Remote from Poland',
            'language_preferences' => 'Polish or English',
            'contract_preferences' => 'B2B',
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
            ->where('jobType.exclusion_examples', 'Manual data entry')
            ->where('jobType.location_rules', 'Remote from Poland')
            ->where('jobType.language_preferences', 'Polish or English')
            ->where('jobType.contract_preferences', 'B2B')
            ->where('jobType.verification_notes', 'Check the employer listing.')
            ->has('jobType.sources', 2));

        $this->put(route('job-types.update', $type), [
            'name' => 'Automation contacts',
            'kind' => 'contact',
            'allow_other_websites' => true,
            'sources' => [
                ['id' => $first->id, 'name' => 'Renamed board', 'url' => 'https://example.test/careers', 'enabled' => false],
            ],
        ])->assertRedirectToRoute('job-types.index');

        $type->refresh();
        $this->assertSame(JobTypeKind::Contact, $type->kind);
        $this->assertTrue($type->allow_other_websites);
        $this->assertSame('Build business workflows.', $type->criteria);
        $this->assertSame($first->id, $type->sources()->sole()->id);
        $this->assertSame('Renamed board', $first->refresh()->name);
        $this->assertFalse($first->enabled);

        $this->put(route('job-types.update', $type), [
            'name' => $type->name,
            'kind' => 'contact',
            'sources' => [],
        ])->assertRedirectToRoute('job-types.index');

        $this->assertDatabaseCount('job_sources', 0);
    }

    public function test_source_updates_cannot_modify_another_types_sources(): void
    {
        $this->actingAs(User::factory()->create());
        $first = JobType::query()->create(['name' => 'First', 'kind' => JobTypeKind::Vacancy]);
        $second = JobType::query()->create(['name' => 'Second', 'kind' => JobTypeKind::Vacancy]);
        $source = $second->sources()->create(['name' => 'Other source', 'url' => 'https://example.test/other', 'enabled' => true]);

        $this->from(route('job-types.edit', $first))
            ->put(route('job-types.update', $first), [
                'name' => 'Attempted change',
                'kind' => 'vacancy',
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
        $type = JobType::query()->create(['name' => 'Types with sources', 'kind' => JobTypeKind::Vacancy]);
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
        $first = JobType::query()->create(['name' => 'First', 'kind' => JobTypeKind::Vacancy]);
        $second = JobType::query()->create(['name' => 'Second', 'kind' => JobTypeKind::Contact]);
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

    public function test_starter_profiles_can_be_seeded_again_without_overwriting_edits(): void
    {
        $this->seed(JobTypeSeeder::class);

        $contact = JobType::query()->where('starter_key', '11')->sole();
        $this->assertSame(JobTypeKind::Contact, $contact->kind);
        $contact->update(['name' => 'My saved recruiting contacts', 'archived_at' => now()]);

        $this->seed(JobTypeSeeder::class);

        $this->assertDatabaseCount('job_types', 11);
        $this->assertSame('My saved recruiting contacts', $contact->refresh()->name);
        $this->assertNotNull($contact->archived_at);
    }
}
