<?php

namespace App\Http\Controllers;

use App\Enums\JobOfferStatus;
use App\Http\Requests\FilterJobOffersRequest;
use App\Http\Requests\UpdateJobOfferReviewRequest;
use App\Http\Resources\JobOfferResource;
use App\Models\JobApplicationEvent;
use App\Models\JobOffer;
use App\Models\JobType;
use App\Services\QueueWorkerStatus;
use App\Support\PostingLanguage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class JobOfferController extends Controller
{
    public function index(FilterJobOffersRequest $request, QueueWorkerStatus $worker): Response|RedirectResponse
    {
        $user = $request->user();
        $filters = $request->validated();
        $sort = $filters['sort'] ?? 'desc';
        $status = JobOfferStatus::tryFrom($filters['status'] ?? '');

        JobOffer::forUser($user)->expireInterruptedCoverLetters();

        $offers = JobOffer::forUser($user)->with(['jobType', 'latestApplicationEvent'])
            ->when(isset($filters['q']), function (Builder $query) use ($filters): void {
                $term = '%'.$filters['q'].'%';
                $query->where(fn (Builder $text) => $text->whereLike('title', $term)->orWhereLike('employer', $term));
            })
            ->when($filters['job_type'] ?? null, fn (Builder $query, $type) => $query->where('job_type_id', $type));

        if ($status) {
            $offers->withStatus($status);
        } else {
            $offers->when($filters['review_status'] ?? null, fn (Builder $query, $review) => $query->where('review_status', $review));
            $sent = fn (Builder $query) => $query->where('sent', true);
            match ($filters['application'] ?? null) {
                'sent' => $offers->whereHas('latestApplicationEvent', $sent),
                'unsent' => $offers->whereDoesntHave('latestApplicationEvent', $sent),
                default => null,
            };
        }

        $page = $offers->orderBy('id', $sort)->paginate(15)->appends($filters);

        if ($page->currentPage() > $page->lastPage()) {
            return to_route('job-offers.index', [...$filters, 'page' => $page->lastPage()]);
        }

        return Inertia::render('offers/Index', [
            'offers' => JobOfferResource::collection($page),
            'queueWorkerOnline' => fn () => $worker->online(),
            'hasCoverLetterTemplate' => Storage::disk('local')->fileExists($user->coverLetterTemplatePath()),
            'coverLetterLanguages' => PostingLanguage::names(),
            'filters' => [
                'q' => $filters['q'] ?? '',
                'job_type' => isset($filters['job_type']) ? (string) $filters['job_type'] : '',
                'status' => $status?->value ?? '',
                'application' => $filters['application'] ?? '',
                'review_status' => $filters['review_status'] ?? '',
                'sort' => $sort,
            ],
            'jobTypes' => fn () => JobType::withTrashed()
                ->whereHas('offers', fn (Builder $query) => $query->forUser($user))
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(JobOffer $jobOffer): Response
    {
        $jobOffer->load(['jobType', 'latestApplicationEvent']);
        $draft = $jobOffer->application_answer_draft;
        $drafting = $jobOffer->draftingApplicationAnswers();

        Inertia::encryptHistory();

        return Inertia::render('offers/Show', [
            'offer' => JobOfferResource::make($jobOffer)->resolve(),
            'importedStatus' => $jobOffer->evidence['imported_status'] ?? null,
            'coverLetter' => $jobOffer->cover_letter_body,
            'applicationAnswers' => [
                'answers' => $draft['answers'] ?? null,
                'drafting' => $drafting,
                'error' => $draft['error'] ?? (isset($draft['attempt']) && ! $drafting
                    ? 'Answer drafting was interrupted. Try drafting answers again.' : null),
            ],
            'applicationHistory' => $jobOffer->applicationEvents()->latest('id')->get()->map(
                fn (JobApplicationEvent $event) => [
                    'id' => $event->id,
                    'sent' => $event->sent,
                    'recordedAt' => $event->created_at?->toIso8601String(),
                    'proposedRate' => $event->proposed_rate,
                    'notes' => $event->notes,
                ],
            ),
        ]);
    }

    public function updateReview(UpdateJobOfferReviewRequest $request, JobOffer $jobOffer): RedirectResponse
    {
        $jobOffer->update($request->validated());

        return back(fallback: route('job-offers.show', $jobOffer));
    }
}
