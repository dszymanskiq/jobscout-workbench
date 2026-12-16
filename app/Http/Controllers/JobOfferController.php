<?php

namespace App\Http\Controllers;

use App\Http\Requests\FilterJobOffersRequest;
use App\Http\Resources\JobOfferResource;
use App\Models\CoverLetter;
use App\Models\JobApplicationEvent;
use App\Models\JobOffer;
use App\Models\JobType;
use App\Services\QueueWorkerStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class JobOfferController extends Controller
{
    public function index(FilterJobOffersRequest $request, QueueWorkerStatus $worker): Response|RedirectResponse
    {
        $user = $request->user();
        $filters = $request->validated();

        CoverLetter::query()->whereHas('jobOffer', fn (Builder $query) => $query->forUser($user))->expireInterrupted();

        $offers = JobOffer::forUser($user)->with([
            'jobType', 'latestApplicationEvent', 'latestCoverLetter:id,job_offer_id,status,error', 'savedCoverLetter:id,job_offer_id',
        ])
            ->when(isset($filters['q']), function (Builder $query) use ($filters): void {
                $term = '%'.$filters['q'].'%';
                $query->where(fn (Builder $text) => $text->whereLike('title', $term)->orWhereLike('employer', $term));
            })
            ->when($filters['job_type'] ?? null, fn (Builder $query, $type) => $query->where('job_type_id', $type));

        $sent = fn (Builder $query) => $query->where('sent', true);
        match ($filters['application'] ?? null) {
            'sent' => $offers->whereHas('latestApplicationEvent', $sent),
            'unsent' => $offers->whereDoesntHave('latestApplicationEvent', $sent),
            default => null,
        };

        $page = $offers->orderByDesc('admitted_at')->orderByDesc('id')->paginate(15)->appends($filters);

        if ($page->currentPage() > $page->lastPage()) {
            return to_route('job-offers.index', [...$filters, 'page' => $page->lastPage()]);
        }

        return Inertia::render('offers/Index', [
            'offers' => JobOfferResource::collection($page),
            'queueWorkerOnline' => fn () => $worker->online(),
            'hasCoverLetterTemplate' => Storage::disk('local')->fileExists($user->coverLetterTemplatePath()),
            'filters' => [
                'q' => $filters['q'] ?? '',
                'job_type' => isset($filters['job_type']) ? (string) $filters['job_type'] : '',
                'application' => $filters['application'] ?? '',
            ],
            'jobTypes' => fn () => JobType::withTrashed()
                ->whereHas('offers', fn (Builder $query) => $query->forUser($user))
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, JobOffer $jobOffer, QueueWorkerStatus $worker): Response
    {
        $jobOffer->load(['jobType', 'latestApplicationEvent']);

        Inertia::encryptHistory();

        return Inertia::render('offers/Show', [
            'offer' => JobOfferResource::make($jobOffer)->resolve(),
            'queueWorkerOnline' => fn () => $worker->online(),
            'coverLetter' => fn () => $this->coverLetter($jobOffer),
            'hasCoverLetterTemplate' => Storage::disk('local')->fileExists($request->user()->coverLetterTemplatePath()),
            'applicationHistory' => $jobOffer->applicationEvents()->latest('id')->get()->map(
                fn (JobApplicationEvent $event) => [
                    'id' => $event->id,
                    'sent' => $event->sent,
                    'recordedAt' => $event->created_at->toIso8601String(),
                ],
            ),
        ]);
    }

    private function coverLetter(JobOffer $offer): array
    {
        $offer->coverLetters()->expireInterrupted();
        $latest = $offer->latestCoverLetter()->first();
        $saved = $latest?->status === 'ready' ? $latest : $offer->savedCoverLetter()->first();

        return [
            'saved' => $saved ? ['id' => $saved->id, 'body' => $saved->body, 'language' => $saved->language] : null,
            'status' => $latest?->status,
            'error' => $latest?->error,
            'postingLanguage' => $offer->evidence['posting_language'] ?? null,
            'employerLanguage' => $offer->evidence['cover_letter_language'] ?? null,
            'maxLength' => $offer->coverLetterMaxLength(),
            'employerLimit' => $offer->evidence['cover_letter_max_length'] ?? null,
            'unaided' => $offer->requiresUnaidedCoverLetter(),
        ];
    }
}
