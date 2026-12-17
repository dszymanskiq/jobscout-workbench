<?php

namespace App\Http\Controllers;

use App\Jobs\DraftApplicationAnswers;
use App\Models\JobOffer;
use App\Services\QueueWorkerStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JobOfferApplicationAnswersController extends Controller
{
    public function __invoke(Request $request, JobOffer $jobOffer, QueueWorkerStatus $worker): RedirectResponse
    {
        abort_if($jobOffer->applicationQuestions() === [], 404);
        $user = $request->user();
        $settings = $user->searchSettings;

        $error = match (true) {
            blank($user->application_profile) => 'Add your experience and portfolio in Settings before drafting answers.',
            $settings?->agent === null => 'Choose a coding agent in Settings to draft answers.',
            default => $worker->errorFor($settings->agent),
        };

        if ($error !== null) {
            throw ValidationException::withMessages(['applicationAnswers' => $error]);
        }

        DB::transaction(function () use ($jobOffer, $settings): void {
            $offer = JobOffer::lockForUpdate()->findOrFail($jobOffer->id);
            if ($offer->draftingApplicationAnswers()) {
                return;
            }

            $attempt = (string) Str::uuid();
            $offer->update(['application_answer_draft' => [
                'attempt' => $attempt,
                'requested_at' => now()->timestamp,
                'answers' => $offer->application_answer_draft['answers'] ?? null,
            ]]);
            DraftApplicationAnswers::dispatch($offer->id, $attempt, $settings->agent, $settings->agent_model);
        }, attempts: 3);

        return to_route('job-offers.show', $jobOffer);
    }
}
