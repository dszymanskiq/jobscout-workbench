<?php

namespace App\Models;

use App\Enums\CodingAgent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['status', 'agent', 'language', 'body', 'error'])]
#[Hidden(['body'])]
class CoverLetter extends Model
{
    public const MAX_LENGTH = 8000;

    public const GENERATION_TIMEOUT = 120;

    public const UNAIDED_MESSAGE = 'The employer asks applicants to write their own letter without assistance.';

    public function jobOffer(): BelongsTo
    {
        return $this->belongsTo(JobOffer::class);
    }

    public static function plainText(string $body): string
    {
        return Str::of($body)->replace(["\r\n", "\r"], "\n")
            ->replaceMatches('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{FFFE}\x{FFFF}]/u', '')
            ->trim()->value();
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn('status', ['queued', 'running']);
    }

    #[Scope]
    protected function expireInterrupted(Builder $query): int
    {
        return $query->where('status', 'running')
            ->where('updated_at', '<=', now()->subSeconds(self::GENERATION_TIMEOUT + 15))
            ->update([
                'status' => 'failed',
                'error' => 'Cover letter generation was interrupted. Try generating it again.',
            ]);
    }

    protected function casts(): array
    {
        return ['agent' => CodingAgent::class, 'body' => 'encrypted'];
    }
}
