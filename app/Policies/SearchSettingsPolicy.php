<?php

namespace App\Policies;

use App\Models\SearchSettings;
use App\Models\User;

class SearchSettingsPolicy
{
    public function view(User $user, SearchSettings $settings): bool
    {
        return $user->id === $settings->user_id;
    }

    public function update(User $user, SearchSettings $settings): bool
    {
        return $this->view($user, $settings);
    }
}
