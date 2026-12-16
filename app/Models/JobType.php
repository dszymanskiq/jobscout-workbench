<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'name', 'criteria', 'exclusions', 'location_rules',
    'allow_other_websites',
    'sort_order',
])]
class JobType extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'exclusions' => 'array',
            'allow_other_websites' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function sources(): HasMany
    {
        return $this->hasMany(JobSource::class);
    }

    public function searchRuns(): HasMany
    {
        return $this->hasMany(JobSearchRun::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(JobOffer::class);
    }

    public function activeRun(): HasOne
    {
        return $this->hasOne(JobSearchRun::class)->ofMany(['id' => 'max'], fn (Builder $query) => $query->active());
    }

    public function lastFinishedRun(): HasOne
    {
        return $this->hasOne(JobSearchRun::class)->ofMany(
            ['finished_at' => 'max', 'id' => 'max'],
            fn (Builder $query) => $query->whereNotNull('finished_at'),
        );
    }

    #[Scope]
    protected function inDisplayOrder(Builder $query): void
    {
        $query->orderByRaw('COALESCE(sort_order, id)')->orderBy('id');
    }
}
