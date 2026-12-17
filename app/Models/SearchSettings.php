<?php

namespace App\Models;

use App\Enums\CodingAgent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['agent', 'agent_model', 'max_results'])]
class SearchSettings extends Model
{
    protected $attributes = [
        'max_results' => 10,
    ];

    protected function casts(): array
    {
        return [
            'agent' => CodingAgent::class,
            'max_results' => 'integer',
        ];
    }
}
