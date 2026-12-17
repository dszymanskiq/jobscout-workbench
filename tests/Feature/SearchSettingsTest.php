<?php

namespace Tests\Feature;

use App\Enums\CodingAgent;
use App\Jobs\RefreshCodingAgentModels;
use App\Models\User;
use App\Services\CodingAgentModelCatalog;
use App\Services\QueueWorkerStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SearchSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_settings_require_authentication_and_use_the_agent_default_model(): void
    {
        $this->get(route('settings.edit'))->assertRedirectToRoute('login');
        $this->put(route('settings.update'))->assertRedirectToRoute('login');

        config([
            'search.executables.codex' => PHP_BINARY,
            'search.executables.opencode' => storage_path('missing-agent'),
        ]);
        Process::fake();
        event(new Looping('job-searches', 'some-other-queue'));
        $this->assertFalse(app(QueueWorkerStatus::class)->online());
        event(new Looping('job-searches', 'job-searches'));

        $this->actingAs(User::factory()->create())->withoutVite()
            ->get(route('settings.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Edit')
                ->where('settings', ['agent' => null, 'agent_model' => null, 'max_results' => 10])
                ->where('queueWorkerOnline', true)
                ->has('agents', 3)
                ->where('agents.0.value', 'codex')
                ->where('agents.0.installed', true)
                ->where('agents.1.value', 'hermes')
                ->where('agents.2.value', 'opencode')
                ->where('agents.2.installed', false));

        event(new WorkerStopping(connectionName: 'job-searches', queue: 'job-searches'));
        $this->assertFalse(app(QueueWorkerStatus::class)->online());
        Process::assertNothingRan();

        $this->assertDatabaseCount('search_settings', 0);
    }

    public function test_search_settings_are_saved_per_account(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($owner)->withoutVite()->put(route('settings.update'), [
            'agent' => 'codex',
            'max_results' => 6,
            'user_id' => $otherUser->id,
        ])->assertRedirectToRoute('settings.edit');

        $settings = $owner->searchSettings()->sole();
        $this->assertSame(CodingAgent::Codex, $settings->agent);

        $this->get(route('settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('settings', ['agent' => 'codex', 'agent_model' => null, 'max_results' => 6]));

        $this->actingAs($otherUser)->get(route('settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('settings', ['agent' => null, 'agent_model' => null, 'max_results' => 10]));

        $this->actingAs($owner)->put(route('settings.update'), [
            'agent' => 'opencode',
            'max_results' => 1,
        ])->assertRedirectToRoute('settings.edit');

        $this->assertDatabaseCount('search_settings', 1);
        $this->assertDatabaseHas('search_settings', [
            'user_id' => $owner->id,
            'agent' => 'opencode',
            'max_results' => 1,
        ]);
    }

    public function test_search_settings_require_a_supported_agent_and_a_positive_integer_cap(): void
    {
        $this->actingAs(User::factory()->create())->from(route('settings.edit'));

        $this->put(route('settings.update'), [
            'agent' => 'example',
            'max_results' => 0,
        ])->assertRedirectToRoute('settings.edit')
            ->assertSessionHasErrors(['agent', 'max_results']);

        $this->put(route('settings.update'), [
            'agent' => 'opencode',
            'max_results' => 2.5,
        ])->assertSessionHasErrors(['max_results']);

        $this->assertDatabaseCount('search_settings', 0);

        $this->put(route('settings.update'), [
            'agent' => 'hermes',
            'max_results' => 3,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('search_settings', ['agent' => 'hermes', 'max_results' => 3]);
    }

    public function test_models_load_on_the_worker_and_can_only_be_selected_for_their_agent(): void
    {
        Queue::fake();
        $url = route('settings.models.refresh', CodingAgent::OpenCode);
        $this->post($url)->assertRedirectToRoute('login');

        $owner = User::factory()->create();
        $this->actingAs($owner)->from(route('settings.edit'))->post($url)->assertSessionHasErrors('agent_model');
        Queue::assertNothingPushed();

        $this->fakeQueueWorker(CodingAgent::OpenCode);
        config(['search.executables.opencode' => PHP_BINARY]);
        Process::fake(fn () => Process::result("provider/editor-model\nprovider/editor-model\n"));
        $this->post($url)->assertRedirectToRoute('settings.edit');
        $this->post($url)->assertRedirectToRoute('settings.edit');

        $catalog = app(CodingAgentModelCatalog::class);
        $this->assertTrue($catalog->state(CodingAgent::OpenCode)['refreshing']);
        Process::assertNothingRan();
        Queue::pushed(RefreshCodingAgentModels::class)->sole()->handle($catalog);
        Process::assertRan(fn ($process) => $process->command === [PHP_BINARY, 'models']);

        $this->get(route('settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('modelCatalogs.opencode.refreshing', false)
            ->where('modelCatalogs.opencode.models', [['id' => 'provider/editor-model', 'label' => 'provider/editor-model']]));

        $settings = route('settings.update');
        $values = ['agent' => 'opencode', 'agent_model' => 'provider/editor-model', 'max_results' => 3];
        $this->put($settings, array_replace($values, ['agent' => 'codex']))->assertSessionHasErrors('agent_model');
        $this->put($settings, $values)->assertSessionHasNoErrors();
        $this->assertSame('provider/editor-model', $owner->searchSettings()->sole()->agent_model);

        Cache::store('database')->forget('jobscout:models:opencode');
        $this->put($settings, array_replace($values, ['max_results' => 5]))->assertSessionHasNoErrors();
        $this->put($settings, ['agent' => 'hermes', 'max_results' => 5])->assertSessionHasNoErrors();
        $this->assertNull($owner->searchSettings()->sole()->agent_model);
    }
}
