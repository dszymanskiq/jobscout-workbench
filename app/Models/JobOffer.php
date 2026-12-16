<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Date;

#[Fillable([
    'job_type_id', 'title', 'employer', 'listing_url', 'url_hash',
    'evidence', 'admitted_at',
])]
class JobOffer extends Model
{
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

    public function coverLetters(): HasMany
    {
        return $this->hasMany(CoverLetter::class);
    }

    public function latestCoverLetter(): HasOne
    {
        return $this->coverLetters()->one()->latestOfMany();
    }

    public function savedCoverLetter(): HasOne
    {
        return $this->coverLetters()->one()->ofMany(['id' => 'max'], fn (Builder $query) => $query->where('status', 'ready'));
    }

    public function coverLetterMaxLength(): int
    {
        return min($this->evidence['cover_letter_max_length'] ?? CoverLetter::MAX_LENGTH, CoverLetter::MAX_LENGTH);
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
        ];
    }
}
