<?php

namespace App\Models;

use App\Enums\CodingAgent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id', 'agent', 'agent_model', 'max_results', 'profile', 'sources',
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

    public function initialCoverage(): array
    {
        return array_map(fn (array $source) => [
            'name' => $source['name'],
            'url' => $source['search_url'] ?? $source['url'],
            'status' => 'pending',
            'pages' => 0,
            'reviewed' => null,
            'admitted' => 0,
            'duplicates' => 0,
            'unverified' => 0,
            'notes' => [],
        ], $this->sources);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn('status', ['queued', 'running']);
    }
}
