<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'job_type_id', 'title', 'employer', 'listing_url', 'url_hash',
    'source_identity', 'posting_fingerprint', 'evidence', 'admitted_at',
])]
class JobOffer extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'evidence' => 'array',
            'admitted_at' => 'datetime',
        ];
    }
}
