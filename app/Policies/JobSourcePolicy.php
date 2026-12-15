<?php

namespace App\Policies;

use App\Models\JobSource;
use App\Models\User;

class JobSourcePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, JobSource $jobSource): bool
    {
        return $jobSource->job_type_id === null;
    }
}
