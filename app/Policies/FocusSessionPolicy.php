<?php

namespace App\Policies;

use App\Models\FocusSession;
use App\Models\User;

class FocusSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, FocusSession $focusSession): bool
    {
        return $user->id === $focusSession->user_id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, FocusSession $focusSession): bool
    {
        return $user->id === $focusSession->user_id;
    }

    public function delete(User $user, FocusSession $focusSession): bool
    {
        return $user->id === $focusSession->user_id;
    }
}
