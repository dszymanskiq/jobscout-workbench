<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name', 'criteria', 'requirements', 'preferences', 'inclusion_examples', 'exclusions', 'location_rules',
    'allow_other_websites',
    'sort_order', 'archived_at',
])]
class JobType extends Model
{
    protected function casts(): array
    {
        return [
            'exclusions' => 'array',
            'allow_other_websites' => 'boolean',
            'archived_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    public function sources(): HasMany
    {
        return $this->hasMany(JobSource::class);
    }

    #[Scope]
    protected function inDisplayOrder(Builder $query): void
    {
        $query->orderByRaw('COALESCE(sort_order, id)')->orderBy('id');
    }
}
