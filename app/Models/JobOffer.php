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
use Illuminate\Support\Str;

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

    public function requiresUnaidedCoverLetter(): bool
    {
        return $this->evidence['cover_letter_unaided'] ?? false;
    }

    public static function coverLetterEvidence(array $data): array
    {
        $language = function (mixed $value): ?string {
            $text = is_string($value) ? Str::squish(CoverLetter::plainText(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5))) : '';

            return $text === '' || Str::length($text) > 80 ? null : $text;
        };
        $limit = $data['cover_letter_max_length'] ?? null;
        $length = is_int($limit) || is_string($limit)
            ? filter_var($limit, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        return [
            'posting_language' => $language($data['posting_language'] ?? null),
            'cover_letter_language' => $language($data['cover_letter_language'] ?? null),
            'cover_letter_max_length' => $length === false ? null : $length,
            'cover_letter_unaided' => ($data['cover_letter_unaided'] ?? null) === true,
        ];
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
