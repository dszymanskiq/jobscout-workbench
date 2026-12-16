<?php

namespace Tests\Feature;

use App\Enums\CodingAgent;
use App\Jobs\GenerateCoverLetter;
use App\Models\CoverLetter;
use App\Models\JobOffer;
use App\Models\JobType;
use App\Models\User;
use App\Services\CodingAgentRunner;
use App\Services\QueueWorkerStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;
use ZipArchive;

class JobOfferCoverLetterTest extends TestCase
{
    use RefreshDatabase;

    public function test_generation_from_the_table_uses_the_posting_language_and_the_current_agent(): void
    {
        Queue::fake();
        config(['search.executables.codex' => PHP_BINARY]);
        $owner = User::factory()->create(['cover_letter_instructions' => 'Mention my confirmed work on payment APIs.']);
        $owner->searchSettings()->create(['agent' => CodingAgent::Codex]);
        $this->fakeQueueWorker(CodingAgent::Codex);
        $offer = $this->offer($owner, [
            'posting_language' => 'Polish',
            'cover_letter_language' => 'English',
            'cover_letter_max_length' => 500,
            'cover_letter_unaided' => true,
            'description' => 'Maintain billing integrations.',
        ]);
        $generate = route('job-offers.cover-letter.generate', $offer);
        $table = route('job-offers.index', ['q' => 'API Engineer']);

        $this->actingAs($owner)->from($table)->post($generate, ['language' => 'English'])->assertRedirect($table);
        $this->from($table)->post($generate)->assertRedirect($table);
        $this->get($table)->assertInertia(fn (Assert $page) => $page
            ->where('offers.data.0.coverLetter.status', 'queued')
            ->where('offers.data.0.coverLetterRevisionId', null)
        );
        $letter = $offer->coverLetters()->sole();
        Queue::assertPushed(GenerateCoverLetter::class, 1);
        $this->assertSame('Polish', $letter->language);
        $this->assertSame(CodingAgent::Codex, $letter->agent);
        $this->get(route('job-offers.cover-letter.text', $offer))->assertNotFound();

        $body = "Dzień dobry,\n\nChętnie pomogę w utrzymaniu integracji płatniczych.\n\nZ poważaniem";
        Process::fake(function (PendingProcess $process) use ($body) {
            $input = json_decode(str($process->input)->afterLast("\n\n")->value(), true);
            $this->assertSame('Polish', $input['language']);
            $this->assertSame(500, $input['max_characters']);
            $this->assertSame('Maintain billing integrations.', $input['duties']);
            $this->assertSame('Mention my confirmed work on payment APIs.', $input['writing_instructions']);
            $this->assertContains('web_search="disabled"', $process->command);
            $this->assertContains('mcp_servers={}', $process->command);
            $this->assertNotContains('--dangerously-bypass-approvals-and-sandbox', $process->command);
            File::put($process->path.'/result.json', json_encode(['body' => $body]));

            return '';
        });

        $job = new GenerateCoverLetter($letter->id);
        $job->handle(app(CodingAgentRunner::class));
        $job->handle(app(CodingAgentRunner::class));
        $this->assertSame('ready', $letter->refresh()->status);
        $this->assertNotSame($body, $letter->getRawOriginal('body'));
        $this->from($table)->post($generate)->assertRedirect($table);
        Queue::assertPushed(GenerateCoverLetter::class, 1);
        Process::assertRanTimes(fn (PendingProcess $process) => true, 1);

        $this->get(route('job-offers.index'))->assertInertia(fn (Assert $page) => $page
            ->where('offers.data.0.coverLetterRevisionId', $letter->id)
            ->where('offers.data.0.coverLetter.status', 'ready')
            ->missing('offers.data.0.body')
        );
        $this->get(route('job-offers.show', $offer))->assertInertia(fn (Assert $page) => $page
            ->where('coverLetter.saved.body', $body)
            ->where('coverLetter.postingLanguage', 'Polish')
            ->where('coverLetter.employerLanguage', 'English')
        );
        $this->get(route('job-offers.cover-letter.text', $offer))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertContent($body);
        $this->assertDatabaseCount('job_application_events', 0);
    }

    public function test_explicit_regeneration_keeps_the_saved_draft_if_the_agent_fails(): void
    {
        Queue::fake();
        config(['search.executables.hermes' => PHP_BINARY]);
        $owner = User::factory()->create();
        $owner->searchSettings()->create(['agent' => CodingAgent::Hermes]);
        $this->fakeQueueWorker(CodingAgent::Hermes);
        $offer = $this->offer($owner, ['posting_language' => 'Polish']);
        $saved = $offer->coverLetters()->create(['body' => 'Existing draft', 'language' => 'Polish', 'status' => 'ready']);

        $this->actingAs($owner)->post(route('job-offers.cover-letter.generate', $offer), [
            'revision_id' => $saved->id,
        ])->assertRedirectToRoute('job-offers.show', $offer);

        Process::fake(fn () => Process::result(errorOutput: 'CLI private data', exitCode: 1));
        $attempt = $offer->coverLetters()->latest('id')->firstOrFail();
        (new GenerateCoverLetter($attempt->id))->handle(app(CodingAgentRunner::class));

        $this->get(route('job-offers.show', $offer))->assertInertia(fn (Assert $page) => $page
            ->where('coverLetter.status', 'failed')
            ->where('coverLetter.saved.id', $saved->id)
            ->where('coverLetter.error', 'Hermes could not complete its task. Check the worker’s agent login and configuration.')
        );
        $this->get(route('job-offers.cover-letter.text', $offer))->assertContent('Existing draft');
    }

    public function test_copy_and_pdf_use_the_requested_saved_revision_and_are_owner_only(): void
    {
        $disk = Storage::fake('local');
        $owner = User::factory()->create();
        $offer = $this->offer($owner);
        $saved = $offer->coverLetters()->create(['body' => 'Initial draft', 'language' => 'Polish', 'status' => 'ready']);
        $update = route('job-offers.cover-letter.update', $offer);
        $text = route('job-offers.cover-letter.text', $offer);
        $pdf = route('job-offers.cover-letter.pdf', $offer);

        $this->actingAs(User::factory()->create());
        $this->post(route('job-offers.cover-letter.generate', $offer))->assertForbidden();
        $this->put($update, ['revision_id' => $saved->id, 'cover_letter_body' => 'Wrong account'])->assertForbidden();
        $this->get($text)->assertForbidden();
        $this->get($pdf)->assertForbidden();

        $body = "Dzień dobry,\n\nProjektuję API & integracje.";
        $this->actingAs($owner)->put($update, ['revision_id' => $saved->id, 'cover_letter_body' => $body])
            ->assertRedirectToRoute('job-offers.show', $offer);
        $this->assertSame('Initial draft', $saved->refresh()->body);
        $this->get($text)->assertContent($body);
        $revision = $offer->savedCoverLetter()->firstOrFail();
        $offer->coverLetters()->create(['body' => 'Newer draft from another tab', 'language' => 'Polish', 'status' => 'ready']);
        $this->get($text."?revision={$revision->id}")->assertContent($body);
        $this->get($text)->assertContent('Newer draft from another tab');
        $foreign = $this->offer($owner)->coverLetters()->create(['body' => 'Different offer', 'language' => 'Polish', 'status' => 'ready']);
        $this->get($text."?revision={$foreign->id}")->assertNotFound();
        $this->get($pdf."?revision={$foreign->id}")->assertNotFound();

        $document = new PhpWord;
        $document->addSection()->addText('${cover_letter}');
        $disk->makeDirectory('cover-letter-templates');
        $document->save($disk->path($owner->coverLetterTemplatePath()), 'Word2007');

        Http::fake(function (Request $request) {
            $this->assertStringEndsWith('/forms/libreoffice/convert', $request->url());
            $multipart = $request->body();
            preg_match('/filename="cover-letter.docx"[^\r]*\r\n(?:[^\r\n]+\r\n)*\r\n(.*?)\r\n--/s', $multipart, $parts);
            $this->assertArrayHasKey(1, $parts);
            $path = tempnam(sys_get_temp_dir(), 'test-letter-');
            File::put($path, $parts[1]);

            try {
                $archive = new ZipArchive;
                $this->assertTrue($archive->open($path));
                $xml = $archive->getFromName('word/document.xml');
                $archive->close();
                $this->assertStringContainsString('Dzień dobry,', $xml);
                $this->assertStringContainsString('<w:br/><w:t></w:t><w:br/>', $xml);
                $this->assertStringContainsString('Projektuję API &amp; integracje.', $xml);
            } finally {
                File::delete($path);
            }

            return Http::response('%PDF-1.7');
        });

        $this->get($pdf."?revision={$revision->id}")->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="cover-letter-example-company-api-engineer.pdf"')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertContent('%PDF-1.7');
        $this->assertDatabaseCount('job_application_events', 0);
    }

    public function test_rejected_edits_do_not_flash_private_cover_letter_text(): void
    {
        $owner = User::factory()->create();
        $offer = $this->offer($owner, ['cover_letter_max_length' => 80]);
        $older = $offer->coverLetters()->create(['body' => 'Earlier draft', 'language' => 'Polish', 'status' => 'ready']);
        $latest = $offer->coverLetters()->create(['body' => 'Current draft', 'language' => 'Polish', 'status' => 'ready']);
        $url = route('job-offers.cover-letter.update', $offer);

        $this->actingAs($owner)->put($url, ['revision_id' => $older->id, 'cover_letter_body' => 'Private rejected draft'])
            ->assertSessionHasErrors('cover_letter_body')
            ->assertSessionMissing('_old_input.cover_letter_body');
        $this->put($url, ['revision_id' => $latest->id, 'cover_letter_body' => str_repeat('a', 81)])
            ->assertSessionHasErrors('cover_letter_body')
            ->assertSessionMissing('_old_input.cover_letter_body');
        $this->put($url, ['revision_id' => $older->id, 'body' => 'Draft from a tab still using the old form'])
            ->assertSessionHasErrors('cover_letter_body')
            ->assertSessionMissing('_old_input.body')
            ->assertSessionMissing('_old_input.cover_letter_body');
    }

    public function test_an_interrupted_attempt_can_be_retried_before_its_old_reservation_expires(): void
    {
        $owner = User::factory()->create();
        $owner->searchSettings()->create(['agent' => CodingAgent::Codex]);
        $offer = $this->offer($owner, ['posting_language' => 'Polish']);
        $saved = $offer->coverLetters()->create(['body' => 'Saved draft', 'language' => 'Polish', 'status' => 'ready']);
        $attempt = $offer->coverLetters()->create(['agent' => CodingAgent::Codex, 'status' => 'queued']);
        GenerateCoverLetter::dispatch($attempt->id);
        $queue = Queue::connection('job-searches');
        $this->assertNotNull($queue->pop('job-searches'));
        $attempt->update(['status' => 'running']);

        $this->travel(CoverLetter::GENERATION_TIMEOUT + 16)->seconds();
        $this->assertNull($queue->pop('job-searches'));
        $this->actingAs($owner)->get(route('job-offers.index'))->assertInertia(fn (Assert $page) => $page
            ->where('offers.data.0.coverLetter.status', 'failed')
            ->where('offers.data.0.coverLetterRevisionId', $saved->id)
        );
        $this->assertSame('failed', $attempt->refresh()->status);

        $this->fakeQueueWorker(CodingAgent::Codex);
        $this->post(route('job-offers.cover-letter.generate', $offer), ['revision_id' => $saved->id])
            ->assertRedirect();
        $this->assertSame('queued', $offer->latestCoverLetter()->firstOrFail()->status);
        $this->assertNotNull($queue->pop('job-searches'));
        $this->assertSame('Saved draft', $offer->savedCoverLetter()->firstOrFail()->body);
    }

    public function test_a_late_result_cannot_replace_the_saved_draft_after_recovery(): void
    {
        $offer = $this->offer(User::factory()->create(), ['posting_language' => 'Polish']);
        $offer->coverLetters()->create(['body' => 'Saved draft', 'language' => 'Polish', 'status' => 'ready']);
        $attempt = $offer->coverLetters()->create([
            'agent' => CodingAgent::Codex,
            'language' => 'Polish',
            'status' => 'queued',
        ]);
        $runner = $this->mock(CodingAgentRunner::class, function ($mock) use ($offer) {
            $mock->shouldReceive('run')->once()->andReturnUsing(function () use ($offer) {
                $this->travel(CoverLetter::GENERATION_TIMEOUT + 16)->seconds();
                $this->assertSame(1, $offer->coverLetters()->expireInterrupted());

                return ['body' => 'Late result'];
            });
        });

        (new GenerateCoverLetter($attempt->id))->handle($runner);

        $this->assertSame('failed', $attempt->refresh()->status);
        $this->assertNull($attempt->body);
        $this->assertSame('Saved draft', $offer->savedCoverLetter()->firstOrFail()->body);
    }

    public function test_old_offers_get_their_language_from_the_original_posting(): void
    {
        Queue::fake();
        config(['search.executables.opencode' => PHP_BINARY]);
        $owner = User::factory()->create(['cover_letter_instructions' => 'Mention my confirmed work on payment APIs.']);
        $owner->searchSettings()->create(['agent' => CodingAgent::OpenCode]);
        $this->fakeQueueWorker(CodingAgent::OpenCode);
        $offer = $this->offer($owner, ['cover_letter_language' => 'English']);
        $this->actingAs($owner)->post(route('job-offers.cover-letter.generate', $offer))
            ->assertRedirectToRoute('job-offers.show', $offer);
        $letter = $offer->coverLetters()->sole();
        $this->assertNull($letter->language);

        Process::fake(function (PendingProcess $process) use ($offer) {
            $prompt = $process->input;
            $permissions = json_decode($process->environment['OPENCODE_CONFIG_CONTENT'], true)['permission'];

            if (isset($permissions['webfetch'])) {
                $this->assertStringEndsWith($offer->listing_url, $prompt);
                $this->assertStringNotContainsString('payment APIs', $prompt);
                $result = ['posting_language' => 'Polish', 'cover_letter_max_length' => 200, 'cover_letter_unaided' => true];
            } else {
                $input = json_decode(str($prompt)->afterLast("\n\n")->value(), true);
                $this->assertSame('Polish', $input['language']);
                $this->assertSame(200, $input['max_characters']);
                $this->assertSame('Mention my confirmed work on payment APIs.', $input['writing_instructions']);
                $result = ['body' => 'Dzień dobry, chętnie dołączę do zespołu.'];
            }

            return json_encode(['type' => 'text', 'part' => ['text' => json_encode($result)]]);
        });

        (new GenerateCoverLetter($letter->id))->handle(app(CodingAgentRunner::class));
        $this->assertSame('Polish', $offer->refresh()->evidence['posting_language']);
        $this->assertSame('English', $offer->evidence['cover_letter_language']);
        $this->assertSame(200, $offer->evidence['cover_letter_max_length']);
        $this->assertSame('Polish', $letter->refresh()->language);
        $this->assertSame('ready', $letter->status);
        Process::assertRanTimes(fn (PendingProcess $process) => true, 2);
    }

    public function test_generation_requires_a_verified_posting_language(): void
    {
        Queue::fake();
        config(['search.executables.hermes' => PHP_BINARY]);
        $owner = User::factory()->create();
        $owner->searchSettings()->create(['agent' => CodingAgent::Hermes]);
        $this->fakeQueueWorker(CodingAgent::Hermes);
        $offer = $this->offer($owner);
        $this->actingAs($owner)->post(route('job-offers.cover-letter.generate', $offer))
            ->assertRedirectToRoute('job-offers.show', $offer);

        Process::fake(fn () => '{"posting_language":null}');
        $letter = $offer->coverLetters()->sole();
        (new GenerateCoverLetter($letter->id))->handle(app(CodingAgentRunner::class));
        $this->assertSame('failed', $letter->refresh()->status);
        $this->assertNull($letter->body);
        Process::assertRanTimes(fn (PendingProcess $process) => true, 1);

        Queue::assertPushed(GenerateCoverLetter::class, 1);
    }

    public function test_a_saved_posting_language_skips_browsing_even_without_a_recorded_limit(): void
    {
        $offer = $this->offer(User::factory()->create());
        $offer->update(['evidence' => ['posting_language' => 'Polish']]);
        $letter = $offer->coverLetters()->create(['status' => 'queued', 'agent' => CodingAgent::Codex]);
        $runner = $this->mock(CodingAgentRunner::class, function ($mock) {
            $mock->shouldReceive('run')->once()
                ->withArgs(function (CodingAgent $agent, string $prompt, float $deadline, bool $browse): bool {
                    $input = json_decode(str($prompt)->afterLast("\n\n")->value(), true);

                    return ! $browse && $input['language'] === 'Polish' && $input['max_characters'] === CoverLetter::MAX_LENGTH;
                })
                ->andReturn(['body' => 'Dzień dobry, chętnie dołączę do zespołu.']);
        });

        (new GenerateCoverLetter($letter->id))->handle($runner);

        $this->assertSame('ready', $letter->refresh()->status);
        $this->assertSame('Dzień dobry, chętnie dołączę do zespołu.', $letter->body);
        $this->assertSame('Polish', $letter->language);
    }

    public function test_generation_reports_an_offline_worker_and_a_missing_codex_login(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $owner->searchSettings()->create(['agent' => CodingAgent::Codex]);
        $offer = $this->offer($owner, ['posting_language' => 'Polish']);
        $url = route('job-offers.cover-letter.generate', $offer);

        $this->actingAs($owner)->post($url)->assertSessionHasErrors([
            'coverLetter' => 'Queue worker unavailable. Start the JobScout worker and try again.',
        ]);

        app(QueueWorkerStatus::class)->publish(['codex' => 'sign_in_required']);
        $this->post($url)->assertSessionHasErrors([
            'coverLetter' => 'Sign in to Codex on the queue worker and try again.',
        ]);
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('cover_letters', 0);
    }

    private function offer(User $owner, array $evidence = []): JobOffer
    {
        $type = JobType::create(['name' => 'Development']);
        $run = $type->searchRuns()->create([
            'user_id' => $owner->id,
            'agent' => CodingAgent::OpenCode,
            'max_results' => 3,
            'profile' => ['name' => $type->name],
            'sources' => [],
        ]);

        return $run->offers()->create([
            'job_type_id' => $type->id,
            'title' => 'API Engineer',
            'employer' => 'Example Company',
            'listing_url' => $url = "https://board.example/jobs/{$run->id}",
            'url_hash' => hash('sha256', $url),
            'evidence' => $evidence + ['cover_letter_max_length' => null],
            'admitted_at' => now(),
        ]);
    }
}
