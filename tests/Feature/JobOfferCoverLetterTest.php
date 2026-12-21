<?php

namespace Tests\Feature;

use App\Enums\CodingAgent;
use App\Jobs\GenerateCoverLetter;
use App\Models\JobOffer;
use App\Models\JobType;
use App\Models\User;
use App\Services\CodingAgentRunner;
use App\Services\CoverLetterTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class JobOfferCoverLetterTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_table_queues_one_letter_in_the_saved_posting_language_without_browsing(): void
    {
        Queue::fake();
        config(['search.executables.codex' => PHP_BINARY]);
        $owner = User::factory()->create([
            'application_profile' => 'I designed and implemented the subscription billing API.',
            'cover_letter_instructions' => 'Use natural first-person language.',
        ]);
        $settings = $owner->searchSettings()->create(['agent' => CodingAgent::Codex, 'agent_model' => 'codex-example']);
        $this->fakeQueueWorker(CodingAgent::Codex);
        $offer = $this->offer($owner, [
            'posting_language' => 'Polish',
            'description' => 'Maintain billing integrations.',
            'cover_letter_max_length' => 10,
            'cover_letter_language' => 'English',
            'cover_letter_unaided' => true,
        ]);
        $generate = route('job-offers.cover-letter.generate', $offer);
        $table = route('job-offers.index', ['q' => 'API Engineer']);

        $this->actingAs($owner)->from($table)->post($generate, ['posting_language' => 'en'])->assertRedirect($table);
        $this->post($generate)->assertRedirect($table);
        Queue::assertPushed(GenerateCoverLetter::class, 1);
        $settings->update(['agent_model' => 'different-model']);

        $this->get($table)->assertInertia(fn (Assert $page) => $page
            ->where('offers.data.0.postingLanguage', 'pl')
            ->where('offers.data.0.coverLetterLanguage', 'pl')
            ->where('offers.data.0.coverLetterStatus', 'queued')
            ->where('offers.data.0.coverLetterVersion', null)
        );

        $body = "Dzień dobry,\n\nChętnie pomogę w utrzymaniu integracji płatniczych.\n\nZ poważaniem";
        Process::fake(function (PendingProcess $process) use ($body) {
            $input = json_decode(str($process->input)->afterLast("\n\n")->value(), true);
            $this->assertSame('pl', $input['language']);
            $modelFlag = array_search('--model', $process->command, true);
            $this->assertNotFalse($modelFlag);
            $this->assertSame('codex-example', $process->command[$modelFlag + 1]);
            $this->assertSame(8000, $input['max_characters']);
            $this->assertSame('Maintain billing integrations.', $input['duties']);
            $this->assertSame('I designed and implemented the subscription billing API.', $input['applicant_profile']);
            $this->assertSame('Use natural first-person language.', $input['writing_instructions']);
            $this->assertContains('web_search="disabled"', $process->command);
            File::put($process->path.'/result.json', json_encode(['body' => $body]));

            return '';
        });

        $job = Queue::pushed(GenerateCoverLetter::class)->sole();
        $job->handle(app(CodingAgentRunner::class));
        $job->handle(app(CodingAgentRunner::class));
        $this->assertSame('ready', $offer->refresh()->cover_letter_status);
        $this->assertSame($body, $offer->cover_letter_body);
        $this->assertNotSame($body, $offer->getRawOriginal('cover_letter_body'));
        Process::assertRanTimes(fn (PendingProcess $process) => true, 1);

        $this->from($table)->post($generate)->assertSessionHasErrors('coverLetter');
        Queue::assertPushed(GenerateCoverLetter::class, 1);

        $this->get($table)->assertInertia(fn (Assert $page) => $page
            ->where('offers.data.0.coverLetterStatus', 'ready')
            ->where('offers.data.0.coverLetterVersion', $offer->cover_letter_version)
            ->missing('offers.data.0.cover_letter_body')
        );
        $this->get(route('job-offers.show', $offer))->assertInertia(fn (Assert $page) => $page->where('coverLetter', $body));
        $this->assertDatabaseCount('job_application_events', 0);
    }

    public function test_a_letter_language_override_is_remembered_separately_from_the_posting(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $owner->searchSettings()->create(['agent' => CodingAgent::Hermes]);
        $this->fakeQueueWorker(CodingAgent::Hermes);
        $offer = $this->offer($owner);
        $generate = route('job-offers.cover-letter.generate', $offer);

        $this->actingAs($owner)->post($generate, ['cover_letter_language' => 'zz'])
            ->assertSessionHasErrors('cover_letter_language');
        Queue::assertNothingPushed();

        $this->post($generate, ['cover_letter_language' => 'en'])->assertRedirectToRoute('job-offers.index');
        $this->get(route('job-offers.index'))->assertInertia(fn (Assert $page) => $page
            ->where('offers.data.0.postingLanguage', 'pl')
            ->where('offers.data.0.coverLetterLanguage', 'en')
            ->where('coverLetterLanguages.en', 'English')
        );

        $runner = $this->mock(CodingAgentRunner::class, function ($mock) {
            $mock->shouldReceive('run')->twice()
                ->withArgs(function (CodingAgent $agent, string $prompt, float $deadline, bool $browse) {
                    $input = json_decode(str($prompt)->afterLast("\n\n")->value(), true);

                    return $agent === CodingAgent::Hermes && ! $browse && $input['language'] === 'en';
                })->andReturn(['body' => 'Dear Hiring Team,']);
        });

        Queue::pushed(GenerateCoverLetter::class)->sole()->handle($runner);
        $this->post($generate, ['version' => $offer->refresh()->cover_letter_version])
            ->assertRedirectToRoute('job-offers.index');
        Queue::pushed(GenerateCoverLetter::class)->last()->handle($runner);

        $this->assertSame('ready', $offer->refresh()->cover_letter_status);
        $this->assertSame('en', $offer->cover_letter_language);
        $this->assertSame('pl', $offer->postingLanguage());
    }

    public function test_an_older_offer_requires_the_owner_to_enter_its_posting_language_once(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $owner->searchSettings()->create(['agent' => CodingAgent::Hermes]);
        $this->fakeQueueWorker(CodingAgent::Hermes);
        $offer = $this->offer($owner, []);
        $generate = route('job-offers.cover-letter.generate', $offer);

        $this->actingAs($owner)->post($generate)->assertSessionHasErrors('posting_language');
        $this->post($generate, ['posting_language' => 'Polish'])->assertSessionHasErrors('posting_language');
        $this->post($generate, ['posting_language' => 'zz'])->assertSessionHasErrors('posting_language');
        Queue::assertNothingPushed();
        $this->post($generate, ['posting_language' => 'pl'])->assertRedirectToRoute('job-offers.index');
        $this->assertSame('pl', $offer->refresh()->evidence['posting_language']);

        $runner = $this->mock(CodingAgentRunner::class, function ($mock) {
            $mock->shouldReceive('run')->once()
                ->withArgs(fn (CodingAgent $agent, string $prompt, float $deadline, bool $browse) => $agent === CodingAgent::Hermes && ! $browse)
                ->andReturn(['body' => 'Dzień dobry']);
        });
        Queue::pushed(GenerateCoverLetter::class)->sole()->handle($runner);
        $offer->refresh();

        $this->post($generate, ['version' => $offer->cover_letter_version])->assertRedirectToRoute('job-offers.index');
        $this->assertSame('pl', $offer->refresh()->evidence['posting_language']);
        Queue::assertPushed(GenerateCoverLetter::class, 2);
    }

    public function test_a_login_failure_only_at_execution_preserves_the_saved_draft(): void
    {
        Queue::fake();
        config(['search.executables.codex' => PHP_BINARY]);
        $owner = User::factory()->create();
        $owner->searchSettings()->create(['agent' => CodingAgent::Codex]);
        $this->fakeQueueWorker(CodingAgent::Codex);
        $offer = $this->offer($owner);
        $version = $this->saveDraft($offer, 'Saved draft');

        $this->actingAs($owner)->post(route('job-offers.cover-letter.generate', $offer), ['version' => $version])
            ->assertRedirectToRoute('job-offers.index');
        Process::fake(fn () => Process::result(errorOutput: 'Not logged in', exitCode: 1));
        Queue::pushed(GenerateCoverLetter::class)->sole()->handle(app(CodingAgentRunner::class));

        $this->assertSame('failed', $offer->refresh()->cover_letter_status);
        $this->assertSame('Sign in to Codex on the queue worker and try again.', $offer->cover_letter_error);
        $this->assertSame($version, $offer->cover_letter_version);
        $this->assertSame('Saved draft', $offer->cover_letter_body);
    }

    public function test_copy_and_pdf_use_the_current_draft_and_reject_stale_versions(): void
    {
        $owner = User::factory()->create();
        $offer = $this->offer($owner);
        $old = $this->saveDraft($offer, 'Older draft');
        $body = "Dzień dobry,\n\nProjektuję API & integracje.";
        $version = $this->saveDraft($offer, $body);
        $text = route('job-offers.cover-letter.text', $offer);
        $pdf = route('job-offers.cover-letter.pdf', $offer);

        $this->actingAs(User::factory()->create());
        $this->get($text."?version={$version}")->assertForbidden();
        $this->get($pdf."?version={$version}")->assertForbidden();
        $this->post(route('job-offers.cover-letter.generate', $offer))->assertForbidden();

        $this->actingAs($owner)->get($text."?version={$old}")->assertConflict();
        $this->get($pdf."?version={$old}")->assertRedirect();
        $this->get($text."?version={$version}")->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertContent($body);

        Storage::fake('local')->put($owner->coverLetterTemplatePath(), 'Template fixture');
        $this->mock(CoverLetterTemplate::class, function ($mock) use ($body) {
            $mock->shouldReceive('pdf')->once()
                ->withArgs(fn (string $path, string $text) => $text === $body)
                ->andReturn('%PDF-1.7');
        });

        $this->get($pdf."?version={$version}")->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="cover-letter-example-company-api-engineer.pdf"')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertContent('%PDF-1.7');
        $this->assertDatabaseCount('job_application_events', 0);
    }

    public function test_an_interrupted_attempt_can_be_retried_before_its_old_reservation_expires(): void
    {
        $owner = User::factory()->create();
        $owner->searchSettings()->create(['agent' => CodingAgent::Codex]);
        $this->fakeQueueWorker(CodingAgent::Codex);
        $offer = $this->offer($owner);
        $version = $this->saveDraft($offer, 'Saved draft');
        $generate = route('job-offers.cover-letter.generate', $offer);
        $this->actingAs($owner)->post($generate, ['version' => $version])->assertRedirect();
        $queue = Queue::connection('job-searches');
        $this->assertNotNull($queue->pop('job-searches'));
        $offer->update(['cover_letter_status' => 'running', 'cover_letter_started_at' => now()]);

        $this->travel(JobOffer::COVER_LETTER_TIMEOUT + 16)->seconds();
        $this->assertNull($queue->pop('job-searches'));
        $this->get(route('job-offers.index'))->assertInertia(fn (Assert $page) => $page
            ->where('offers.data.0.coverLetterStatus', 'failed')
            ->where('offers.data.0.coverLetterVersion', $version)
        );

        $this->fakeQueueWorker(CodingAgent::Codex);
        $this->post($generate, ['version' => $version])->assertRedirect();
        $this->assertSame('queued', $offer->refresh()->cover_letter_status);
        $this->assertNotNull($queue->pop('job-searches'));
        $this->assertSame('Saved draft', $offer->cover_letter_body);
    }

    public function test_a_late_result_cannot_replace_the_saved_draft_after_recovery(): void
    {
        $offer = $this->offer(User::factory()->create());
        $version = $this->saveDraft($offer, 'Saved draft');
        $attempt = (string) Str::uuid();
        $offer->update(['cover_letter_attempt' => $attempt, 'cover_letter_status' => 'queued']);
        $runner = $this->mock(CodingAgentRunner::class, function ($mock) use ($offer) {
            $mock->shouldReceive('run')->once()->andReturnUsing(function () use ($offer) {
                $this->travel(JobOffer::COVER_LETTER_TIMEOUT + 16)->seconds();
                $this->assertSame(1, JobOffer::whereKey($offer->id)->expireInterruptedCoverLetters());

                return ['body' => 'Late result'];
            });
        });

        (new GenerateCoverLetter($offer->id, $attempt, CodingAgent::Codex))->handle($runner);

        $this->assertSame('failed', $offer->refresh()->cover_letter_status);
        $this->assertSame($version, $offer->cover_letter_version);
        $this->assertSame('Saved draft', $offer->cover_letter_body);
    }

    public function test_generation_reports_an_offline_worker_before_queueing(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $owner->searchSettings()->create(['agent' => CodingAgent::Codex]);
        $offer = $this->offer($owner);

        $this->actingAs($owner)->post(route('job-offers.cover-letter.generate', $offer))->assertSessionHasErrors([
            'coverLetter' => 'Queue worker unavailable. Start the JobScout worker and try again.',
        ]);

        Queue::assertNothingPushed();
        $this->assertNull($offer->refresh()->cover_letter_status);
    }

    private function saveDraft(JobOffer $offer, string $body): string
    {
        $version = (string) Str::uuid();
        $offer->update([
            'cover_letter_body' => $body,
            'cover_letter_version' => $version,
            'cover_letter_status' => 'ready',
        ]);

        return $version;
    }

    private function offer(User $owner, array $evidence = ['posting_language' => 'pl']): JobOffer
    {
        $type = JobType::create(['name' => 'Development']);
        $run = $type->searchRuns()->create([
            'user_id' => $owner->id, 'agent' => CodingAgent::OpenCode,
            'max_results' => 3, 'profile' => ['name' => $type->name], 'sources' => [],
        ]);

        return $run->offers()->create([
            'job_type_id' => $type->id,
            'title' => 'API Engineer',
            'employer' => 'Example Company',
            'listing_url' => $url = "https://board.example/jobs/{$run->id}",
            'url_hash' => hash('sha256', $url),
            'evidence' => $evidence,
            'admitted_at' => now(),
        ]);
    }
}
