<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['sent', 'proposed_rate', 'notes'])]
class JobApplicationEvent extends Model
{
    const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['sent' => 'boolean'];
    }
}
