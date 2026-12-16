<?php

namespace App\Policies;

use App\Models\JobSearchRun;
use App\Models\User;

class JobSearchRunPolicy
{
    public function view(User $user, JobSearchRun $run): bool
    {
        return $run->user_id === $user->id;
    }
}
