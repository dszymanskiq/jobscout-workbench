<?php

namespace App\Models;

use App\Enums\JobTypeKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name', 'kind', 'criteria', 'inclusion_examples', 'exclusion_examples', 'location_rules',
    'language_preferences', 'contract_preferences', 'verification_notes', 'allow_other_websites',
    'sort_order', 'archived_at', 'starter_key',
])]
class JobType extends Model
{
    protected function casts(): array
    {
        return [
            'kind' => JobTypeKind::class,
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
