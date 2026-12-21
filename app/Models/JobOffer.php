<?php

namespace App\Models;

use App\Enums\JobOfferReviewStatus;
use App\Enums\JobOfferStatus;
use App\Support\PostingLanguage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Date;

#[Fillable([
    'job_type_id', 'title', 'employer', 'listing_url', 'url_hash',
    'evidence', 'admitted_at', 'review_status', 'application_answer_draft',
    'cover_letter_body', 'cover_letter_version', 'cover_letter_attempt',
    'cover_letter_status', 'cover_letter_error', 'cover_letter_started_at', 'cover_letter_language',
])]
#[Hidden(['cover_letter_body', 'cover_letter_attempt', 'application_answer_draft'])]
class JobOffer extends Model
{
    public const COVER_LETTER_TIMEOUT = 120;

    public $timestamps = false;

    public function jobType(): BelongsTo
    {
        return $this->belongsTo(JobType::class)->withTrashed();
    }

    public function jobSearchRun(): BelongsTo
    {
        return $this->belongsTo(JobSearchRun::class);
    }

    public function applicationEvents(): HasMany
    {
        return $this->hasMany(JobApplicationEvent::class);
    }

    public function latestApplicationEvent(): HasOne
    {
        return $this->applicationEvents()->one()->latestOfMany();
    }

    public function offerStatus(): JobOfferStatus
    {
        return $this->latestApplicationEvent?->sent
            ? JobOfferStatus::Applied
            : JobOfferStatus::fromReviewStatus($this->review_status);
    }

    #[Scope]
    protected function withStatus(Builder $query, JobOfferStatus $status): void
    {
        $sent = fn (Builder $events) => $events->where('sent', true);

        if ($status === JobOfferStatus::Applied) {
            $query->whereHas('latestApplicationEvent', $sent);

            return;
        }

        $query->where('review_status', $status->reviewStatus()->value)
            ->whereDoesntHave('latestApplicationEvent', $sent);
    }

    public function postingLanguage(): ?string
    {
        return PostingLanguage::code($this->evidence['posting_language'] ?? null);
    }

    public function coverLetterLanguage(): ?string
    {
        return $this->cover_letter_language ?? $this->postingLanguage();
    }

    public function applicationQuestions(): array
    {
        return $this->evidence['application']['questions'] ?? [];
    }

    public function draftingApplicationAnswers(): bool
    {
        return ($this->application_answer_draft['requested_at'] ?? 0) > now()->subMinutes(10)->timestamp;
    }

    #[Scope]
    protected function expireInterruptedCoverLetters(Builder $query): int
    {
        return $query->where('cover_letter_status', 'running')
            ->where('cover_letter_started_at', '<=', now()->subSeconds(self::COVER_LETTER_TIMEOUT + 15))
            ->update([
                'cover_letter_status' => 'failed',
                'cover_letter_error' => 'Cover letter generation was interrupted. Try generating it again.',
                'cover_letter_attempt' => null,
            ]);
    }

    #[Scope]
    protected function forUser(Builder $query, User $user): void
    {
        $query->whereRelation('jobSearchRun', 'user_id', $user->id);
    }

    #[Scope]
    protected function admittedToday(Builder $query): void
    {
        $today = Date::today(config('app.local_timezone'))->toImmutable();

        $query->where('admitted_at', '>=', $today->utc())
            ->where('admitted_at', '<', $today->addDay()->utc());
    }

    protected function casts(): array
    {
        return [
            'evidence' => 'array',
            'admitted_at' => 'datetime',
            'review_status' => JobOfferReviewStatus::class,
            'application_answer_draft' => 'encrypted:array',
            'cover_letter_body' => 'encrypted',
            'cover_letter_started_at' => 'datetime',
        ];
    }
}
