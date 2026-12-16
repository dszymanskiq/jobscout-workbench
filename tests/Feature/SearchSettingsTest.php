<?php

namespace Tests\Feature;

use App\Enums\CodingAgent;
use App\Models\User;
use App\Services\QueueWorkerStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\Facades\Process;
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
        Process::fake();
        event(new Looping('job-searches', 'some-other-queue'));
        $this->assertFalse(app(QueueWorkerStatus::class)->online());
        event(new Looping('job-searches', 'job-searches'));

        $this->actingAs(User::factory()->create())->withoutVite()
            ->get(route('settings.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Edit')
                ->where('settings', ['agent' => null, 'max_results' => 10])
                ->where('queueWorkerOnline', true)
                ->has('agents', 3)
                ->where('agents.0.value', 'codex')
                ->where('agents.0.status', 'available')
                ->where('agents.1.value', 'hermes')
                ->where('agents.2.value', 'opencode')
                ->where('agents.2.status', 'missing'));

        event(new WorkerStopping(connectionName: 'job-searches', queue: 'job-searches'));
        $this->assertFalse(app(QueueWorkerStatus::class)->online());

        $this->assertDatabaseCount('search_settings', 0);
    }

    public function test_worker_heartbeats_do_not_recheck_codex_login_and_report_probe_errors_accurately(): void
    {
        config(['search.executables.codex' => PHP_BINARY]);
        $loginError = 'Could not load configuration';
        Process::fake(function () use (&$loginError) {
            return Process::result(errorOutput: $loginError, exitCode: 1);
        });
        event(new Looping('job-searches', 'job-searches'));
        $worker = app(QueueWorkerStatus::class);
        $this->assertSame('check_failed', $worker->agents()['codex']);

        $this->travel(15)->seconds();
        event(new Looping('job-searches', 'job-searches'));
        $this->travel(8)->seconds();
        $this->assertTrue($worker->online());
        Process::assertRanTimes(fn (PendingProcess $process) => true, 1);

        $loginError = 'Not logged in';
        $this->travel(8)->seconds();
        event(new Looping('job-searches', 'job-searches'));
        $this->assertSame('sign_in_required', $worker->agents()['codex']);
        Process::assertRanTimes(fn (PendingProcess $process) => true, 2);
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
            ->where('settings', ['agent' => 'codex', 'max_results' => 6]));

        $this->actingAs($otherUser)->get(route('settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('settings', ['agent' => null, 'max_results' => 10]));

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
}
