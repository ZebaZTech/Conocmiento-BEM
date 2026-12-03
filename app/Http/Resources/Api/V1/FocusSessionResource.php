<?php

namespace App\Http\Resources\Api\V1;

use App\Models\FocusSession;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * @property-read FocusSession $resource
 * @property int $id
 * @property int $minutes
 * @property bool $completed
 * @property Carbon|null $started_at
 * @property Task|null $task
 */
class FocusSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'minutes' => $this->minutes,
            'completed' => $this->completed,
            'started_at' => $this->started_at?->toISOString(),
            'task' => $this->whenLoaded('task', fn () => $this->task ? [
                'id' => $this->task->id,
                'title' => $this->task->title,
            ] : null),
        ];
    }
}
