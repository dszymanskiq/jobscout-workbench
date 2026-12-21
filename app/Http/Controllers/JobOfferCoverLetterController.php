<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerateCoverLetterRequest;
use App\Http\Responses\CoverLetterPdfResponse;
use App\Jobs\GenerateCoverLetter;
use App\Models\JobOffer;
use App\Services\CoverLetterTemplate;
use App\Services\QueueWorkerStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;

class JobOfferCoverLetterController extends Controller
{
    private const STALE_DRAFT_MESSAGE = 'The saved draft has changed. Refresh Offers to use the current draft.';

    public function generate(GenerateCoverLetterRequest $request, JobOffer $jobOffer, QueueWorkerStatus $worker): RedirectResponse
    {
        $settings = $request->user()->searchSettings()->first();
        $agent = $settings?->agent;

        $error = $agent === null
            ? 'Choose a coding agent in Settings to generate a letter.'
            : $worker->errorFor($agent);

        if ($error !== null) {
            throw ValidationException::withMessages(['coverLetter' => $error]);
        }

        DB::transaction(function () use ($agent, $settings, $jobOffer, $request): void {
            JobOffer::whereKey($jobOffer->id)->expireInterruptedCoverLetters();
            $offer = JobOffer::lockForUpdate()->findOrFail($jobOffer->id);
            if (in_array($offer->cover_letter_status, ['queued', 'running'], true)) {
                return;
            }

            if ($offer->cover_letter_version !== $request->validated('version')) {
                throw ValidationException::withMessages(['coverLetter' => self::STALE_DRAFT_MESSAGE]);
            }

            $attempt = (string) Str::uuid();
            $changes = [
                'cover_letter_language' => $request->validated('cover_letter_language') ?? $offer->cover_letter_language,
                'cover_letter_attempt' => $attempt,
                'cover_letter_status' => 'queued',
                'cover_letter_error' => null,
                'cover_letter_started_at' => null,
            ];

            $postingLanguage = $request->validated('posting_language');
            if ($postingLanguage !== null && $offer->postingLanguage() === null) {
                $changes['evidence'] = [...$offer->evidence, 'posting_language' => $postingLanguage];
            }

            $offer->update($changes);
            GenerateCoverLetter::dispatch($offer->id, $attempt, $agent, $settings->agent_model);
        }, attempts: 3);

        return back(fallback: route('job-offers.index'));
    }

    public function text(Request $request, JobOffer $jobOffer): Response
    {
        abort_if($jobOffer->cover_letter_version === null, 404);
        abort_unless($this->showsCurrentDraft($request, $jobOffer), 409, self::STALE_DRAFT_MESSAGE);

        return response($jobOffer->cover_letter_body, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function download(Request $request, JobOffer $jobOffer, CoverLetterTemplate $template): CoverLetterPdfResponse|RedirectResponse
    {
        abort_if($jobOffer->cover_letter_version === null, 404);
        $disk = Storage::disk('local');
        $path = $request->user()->coverLetterTemplatePath();

        try {
            if (! $this->showsCurrentDraft($request, $jobOffer)) {
                throw new RuntimeException(self::STALE_DRAFT_MESSAGE);
            }

            if (! $disk->fileExists($path)) {
                throw new RuntimeException('Upload a DOCX template in Settings to download a PDF.');
            }

            $pdf = $template->pdf($disk->path($path), $jobOffer->cover_letter_body);
        } catch (RuntimeException $exception) {
            Inertia::flash('cover_letter_error', $exception->getMessage());

            return back(fallback: route('job-offers.index'));
        }

        $filename = Str::limit(Str::slug("{$jobOffer->employer} {$jobOffer->title}"), 120, '');
        $filename = $filename === '' ? 'cover-letter.pdf' : "cover-letter-{$filename}.pdf";

        return new CoverLetterPdfResponse($pdf, $filename);
    }

    private function showsCurrentDraft(Request $request, JobOffer $offer): bool
    {
        return $request->query('version') === $offer->cover_letter_version;
    }
}
