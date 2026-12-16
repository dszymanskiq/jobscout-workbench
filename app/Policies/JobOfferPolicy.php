<?php

namespace App\Policies;

use App\Models\JobOffer;
use App\Models\User;

class JobOfferPolicy
{
    public function view(User $user, JobOffer $jobOffer): bool
    {
        return $jobOffer->jobSearchRun->user_id === $user->id;
    }

    public function update(User $user, JobOffer $jobOffer): bool
    {
        return $this->view($user, $jobOffer);
    }
}
