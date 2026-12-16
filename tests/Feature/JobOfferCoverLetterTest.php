<?php

namespace Tests\Feature;

use App\Enums\CodingAgent;
use App\Jobs\GenerateCoverLetter;
use App\Models\JobOffer;
use App\Models\JobType;
use App\Models\User;
use App\Services\CodingAgentRunner;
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

    public function test_generation_uses_the_required_language_and_current_agent_and_reuses_the_saved_revision(): void
    {
        Queue::fake();
        config(['search.executables.codex' => PHP_BINARY]);
        $owner = User::factory()->create(['cover_letter_instructions' => 'Mention my confirmed work on payment APIs.']);
        $owner->searchSettings()->create(['agent' => CodingAgent::Codex]);
        $offer = $this->offer($owner, [
            'posting_language' => 'Polish',
            'cover_letter_language' => 'English',
            'cover_letter_max_length' => 500,
            'description' => 'Maintain billing integrations.',
        ]);
        $generate = route('job-offers.cover-letter.generate', $offer);

        $this->actingAs($owner)->post($generate, ['language' => 'Polish'])->assertRedirectToRoute('job-offers.show', $offer);
        $this->post($generate)->assertRedirectToRoute('job-offers.show', $offer);
        $letter = $offer->coverLetters()->sole();
        Queue::assertPushed(GenerateCoverLetter::class, 1);
        $this->assertSame('English', $letter->language);
        $this->assertSame(CodingAgent::Codex, $letter->agent);
        $this->get(route('job-offers.cover-letter.text', $offer))->assertNotFound();

        $body = "Dear hiring team,\n\nI would like to help maintain your billing integrations.\n\nKind regards";
        Process::fake(function (PendingProcess $process) use ($body) {
            $input = json_decode(str($process->input)->afterLast("\n\n")->value(), true);
            $this->assertSame('English', $input['language']);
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
        $this->post($generate)->assertRedirectToRoute('job-offers.show', $offer);
        Queue::assertPushed(GenerateCoverLetter::class, 1);
        Process::assertRanTimes(fn (PendingProcess $process) => true, 1);

        $this->get(route('job-offers.index'))->assertInertia(fn (Assert $page) => $page
            ->where('offers.data.0.hasCoverLetter', true)
            ->missing('offers.data.0.body')
        );
        $this->get(route('job-offers.show', $offer))->assertInertia(fn (Assert $page) => $page
            ->where('coverLetter.saved.body', $body)
            ->where('coverLetter.postingLanguage', 'Polish')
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
        $offer = $this->offer($owner);
        $saved = $offer->coverLetters()->create(['body' => 'Existing draft', 'language' => 'Polish', 'status' => 'ready']);

        $this->actingAs($owner)->post(route('job-offers.cover-letter.generate', $offer), [
            'language' => 'Polish', 'revision_id' => $saved->id,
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

    public function test_edit_copy_and_pdf_use_the_latest_saved_body_and_are_owner_only(): void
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
        $this->put($update, ['revision_id' => $saved->id, 'body' => 'Wrong account'])->assertForbidden();
        $this->get($text)->assertForbidden();
        $this->get($pdf)->assertForbidden();

        $body = "Dzień dobry,\n\nProjektuję API & integracje.";
        $this->actingAs($owner)->put($update, ['revision_id' => $saved->id, 'body' => $body])
            ->assertRedirectToRoute('job-offers.show', $offer);
        $this->put($update, ['revision_id' => $saved->id, 'body' => 'Stale edit'])->assertSessionHasErrors('body');
        $this->assertSame('Initial draft', $saved->refresh()->body);
        $this->get($text)->assertContent($body);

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

        $this->get($pdf)->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="cover-letter-example-company-api-engineer.pdf"')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertContent('%PDF-1.7');
        $this->assertDatabaseCount('job_application_events', 0);
    }

    public function test_old_offers_require_a_language_and_generation_honors_an_unaided_rule(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $owner->searchSettings()->create(['agent' => CodingAgent::OpenCode]);

        $offer = $this->offer($owner);
        $this->actingAs($owner)->post(route('job-offers.cover-letter.generate', $offer))->assertSessionHasErrors('language');
        Queue::assertNothingPushed();
        $this->post(route('job-offers.cover-letter.generate', $offer), ['language' => 'Polish'])
            ->assertRedirectToRoute('job-offers.show', $offer);
        $this->assertSame('Polish', $offer->coverLetters()->sole()->language);

        $unaided = $this->offer($owner, ['posting_language' => 'Polish', 'cover_letter_unaided' => true]);
        $this->post(route('job-offers.cover-letter.generate', $unaided))->assertSessionHasErrors('coverLetter');
        Queue::assertPushed(GenerateCoverLetter::class, 1);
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
            'evidence' => $evidence,
            'admitted_at' => now(),
        ]);
    }
}
