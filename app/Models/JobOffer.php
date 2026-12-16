<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

#[Fillable([
    'job_type_id', 'title', 'employer', 'listing_url', 'url_hash',
    'evidence', 'admitted_at',
])]
class JobOffer extends Model
{
    public $timestamps = false;

    #[Scope]
    protected function admittedToday(Builder $query): void
    {
        $today = Date::today(config('search.reporting_timezone'))->toImmutable();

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
