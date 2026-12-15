<?php

namespace Tests\Feature;

use App\Enums\CodingAgent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SearchSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_settings_require_authentication_and_have_agent_only_defaults(): void
    {
        $this->get(route('settings.edit'))->assertRedirectToRoute('login');
        $this->put(route('settings.update'))->assertRedirectToRoute('login');

        config([
            'search.executables.codex' => PHP_BINARY,
            'search.executables.opencode' => storage_path('missing-agent'),
        ]);

        $this->actingAs(User::factory()->create())->withoutVite()
            ->get(route('settings.edit'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewHas('page.encryptHistory', true)
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Edit')
                ->where('settings.agent', null)
                ->where('settings.max_results', 10)
                ->has('agents', 3)
                ->where('agents.0.value', 'codex')
                ->where('agents.0.supports_profile', true)
                ->where('agents.0.installed', true)
                ->where('agents.1.value', 'hermes')
                ->where('agents.2.value', 'opencode')
                ->where('agents.2.supports_profile', false)
                ->where('agents.2.installed', false));

        $this->assertDatabaseCount('search_settings', 0);
    }

    public function test_settings_are_saved_per_account_and_private_letter_details_are_encrypted(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($owner)->withoutVite()->put(route('settings.update'), [
            'agent' => 'codex',
            'agent_profile' => 'job-search',
            'agent_model' => 'sample-model',
            'max_results' => 6,
            'search_languages' => 'Polish or English',
            'contract_preferences' => 'Prefer permanent contracts',
            'candidate_facts' => 'Built an internal dashboard.',
            'letter_style' => 'Use short paragraphs.',
            'candidate_name' => 'Example Candidate',
            'candidate_contact' => 'candidate@example.test',
            'letter_branding' => 'Application',
            'user_id' => $otherUser->id,
        ])->assertRedirectToRoute('settings.edit');

        $settings = $owner->searchSettings()->sole();
        $this->assertSame(CodingAgent::Codex, $settings->agent);
        $this->assertSame('Built an internal dashboard.', $settings->candidate_facts);
        $this->assertNotSame($settings->candidate_facts, $settings->getRawOriginal('candidate_facts'));
        $this->assertNotSame($settings->candidate_contact, $settings->getRawOriginal('candidate_contact'));

        $this->get(route('settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('settings.agent_profile', 'job-search')
            ->where('settings.agent_model', 'sample-model')
            ->where('settings.max_results', 6)
            ->where('settings.search_languages', 'Polish or English')
            ->where('settings.contract_preferences', 'Prefer permanent contracts')
            ->where('settings.candidate_name', 'Example Candidate'));

        $this->actingAs($otherUser)->get(route('settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('settings.agent', null)
            ->where('settings.candidate_facts', null));

        $this->actingAs($owner)->put(route('settings.update'), [
            'agent' => 'opencode',
            'agent_model' => 'provider/model',
            'max_results' => 1,
        ])->assertRedirectToRoute('settings.edit');

        $this->assertDatabaseCount('search_settings', 1);
        $this->assertDatabaseHas('search_settings', [
            'user_id' => $owner->id,
            'agent' => 'opencode',
            'agent_profile' => null,
            'agent_model' => 'provider/model',
            'max_results' => 1,
        ]);
    }

    public function test_search_settings_validate_agent_cap_and_profile_support(): void
    {
        $this->actingAs(User::factory()->create())->from(route('settings.edit'));

        $this->put(route('settings.update'), [
            'agent' => 'example',
            'max_results' => 0,
            'candidate_facts' => 'Private details',
        ])->assertRedirectToRoute('settings.edit')
            ->assertSessionHasErrors(['agent', 'max_results'])
            ->assertSessionMissing('_old_input.candidate_facts');

        $this->put(route('settings.update'), [
            'agent' => 'opencode',
            'agent_profile' => 'job-search',
            'max_results' => 2.5,
        ])->assertSessionHasErrors(['agent_profile', 'max_results']);

        $this->assertDatabaseCount('search_settings', 0);

        $this->put(route('settings.update'), [
            'agent' => 'hermes',
            'agent_profile' => 'job-search',
            'max_results' => 3,
        ])->assertSessionHasNoErrors();
    }
}
