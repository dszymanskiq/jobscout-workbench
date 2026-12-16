<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerateCoverLetterRequest;
use App\Http\Requests\UpdateCoverLetterRequest;
use App\Jobs\GenerateCoverLetter;
use App\Models\CoverLetter;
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
    public function generate(GenerateCoverLetterRequest $request, JobOffer $jobOffer, QueueWorkerStatus $worker): RedirectResponse
    {
        $agent = $request->user()->searchSettings()->first()?->agent;

        $error = match (true) {
            $jobOffer->requiresUnaidedCoverLetter() => CoverLetter::UNAIDED_MESSAGE,
            $agent === null => 'Choose a coding agent in Settings to generate a letter.',
            default => $worker->errorFor($agent),
        };

        if ($error !== null) {
            throw ValidationException::withMessages(['coverLetter' => $error]);
        }

        DB::transaction(function () use ($agent, $jobOffer, $request): void {
            $offer = JobOffer::query()->lockForUpdate()->findOrFail($jobOffer->id);
            $offer->coverLetters()->expireInterrupted();
            $saved = $offer->savedCoverLetter()->first();
            if ($offer->coverLetters()->active()->exists() || ($saved && $saved->id !== $request->integer('revision_id'))) {
                return;
            }

            $letter = $offer->coverLetters()->create([
                'agent' => $agent,
                'language' => $offer->evidence['posting_language'] ?? null,
                'status' => 'queued',
            ]);
            GenerateCoverLetter::dispatch($letter->id);
        }, attempts: 3);

        return back(fallback: route('job-offers.show', $jobOffer));
    }

    public function update(UpdateCoverLetterRequest $request, JobOffer $jobOffer): RedirectResponse
    {
        DB::transaction(function () use ($request, $jobOffer): void {
            $offer = JobOffer::query()->lockForUpdate()->findOrFail($jobOffer->id);
            $offer->coverLetters()->expireInterrupted();
            $letter = $offer->savedCoverLetter()->firstOrFail();

            if ($offer->coverLetters()->active()->exists() || $letter->id !== $request->integer('revision_id')) {
                throw ValidationException::withMessages(['cover_letter_body' => 'A newer draft is being prepared or has been saved. Refresh the offer before editing.']);
            }

            $body = $request->validated('cover_letter_body');
            if ($letter->body !== $body) {
                $offer->coverLetters()->create(['body' => $body, 'language' => $letter->language, 'status' => 'ready']);
            }
        }, attempts: 3);

        return to_route('job-offers.show', $jobOffer);
    }

    public function text(Request $request, JobOffer $jobOffer): Response
    {
        return response($this->revision($request, $jobOffer)->body, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function download(Request $request, JobOffer $jobOffer, CoverLetterTemplate $template): Response|RedirectResponse
    {
        $letter = $this->revision($request, $jobOffer);
        $disk = Storage::disk('local');
        $path = $request->user()->coverLetterTemplatePath();

        try {
            if (! $disk->fileExists($path)) {
                throw new RuntimeException('Upload a DOCX template in Settings to download a PDF.');
            }

            $pdf = $template->pdf($disk->path($path), $letter->body);
        } catch (RuntimeException $exception) {
            Inertia::flash('cover_letter_error', $exception->getMessage());

            return back(fallback: route('job-offers.show', $jobOffer));
        }

        $filename = Str::limit(Str::slug("{$jobOffer->employer} {$jobOffer->title}"), 120, '');
        $filename = $filename === '' ? 'cover-letter.pdf' : "cover-letter-{$filename}.pdf";

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function revision(Request $request, JobOffer $offer): CoverLetter
    {
        if ($request->has('revision')) {
            return $offer->coverLetters()->where('status', 'ready')->findOrFail($request->integer('revision'));
        }

        return $offer->savedCoverLetter()->firstOrFail();
    }
}
