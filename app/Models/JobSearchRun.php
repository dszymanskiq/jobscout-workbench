<?php

namespace App\Models;

use App\Enums\CodingAgent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id', 'agent', 'max_results', 'profile', 'sources',
    'status', 'finish_reason', 'coverage', 'started_at', 'finished_at',
])]
class JobSearchRun extends Model
{
    protected function casts(): array
    {
        return [
            'agent' => CodingAgent::class,
            'max_results' => 'integer',
            'profile' => 'array',
            'sources' => 'array',
            'coverage' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function offers(): HasMany
    {
        return $this->hasMany(JobOffer::class);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn('status', ['queued', 'running']);
    }
}
