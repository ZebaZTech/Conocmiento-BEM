<?php

namespace App\Services;

use App\Models\FocusSession;
use App\Models\User;

class FocusSessionRecorder
{
    public function record(User $user, array $data): FocusSession
    {
        $data['user_id'] = $user->id;
        $data['minutes'] = (int) $data['minutes'];
        $data['completed'] = filter_var($data['completed'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $data['started_at'] = now();

        $session = FocusSession::create($data);

        if ($session->completed && $session->task && $session->task->status === 'pendiente') {
            $session->task->update(['status' => 'en_progreso']);
        }

        return $session;
    }
}
