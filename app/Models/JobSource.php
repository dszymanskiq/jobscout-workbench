<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'url', 'search_url', 'search_instructions', 'enabled'])]
class JobSource extends Model
{
    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    #[Scope]
    protected function global(Builder $query): void
    {
        $query->whereNull('job_type_id');
    }
}
