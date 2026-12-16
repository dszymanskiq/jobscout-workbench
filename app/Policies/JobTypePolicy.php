<?php

namespace App\Policies;

use App\Models\JobType;
use App\Models\User;

class JobTypePolicy
{
    // The authenticated owner manages the profiles in this single-owner workspace.
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, JobType $jobType): bool
    {
        return true;
    }

    public function search(User $user, JobType $jobType): bool
    {
        return ! $jobType->trashed();
    }

    public function delete(User $user, JobType $jobType): bool
    {
        return true;
    }

    public function restore(User $user, JobType $jobType): bool
    {
        return true;
    }
}
