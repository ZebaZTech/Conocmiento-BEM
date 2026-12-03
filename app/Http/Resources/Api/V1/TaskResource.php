<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Category;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * @property-read Task $resource
 * @property int $id
 * @property string $title
 * @property string|null $notes
 * @property string $status
 * @property int $estimated_cycles
 * @property int $completed_cycles
 * @property Category|null $category
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'notes' => $this->notes,
            'status' => $this->status,
            'estimated_cycles' => $this->estimated_cycles,
            'completed_cycles' => (int) ($this->completed_cycles ?? 0),
            'category' => $this->whenLoaded('category', fn () => $this->category ? new CategoryResource($this->category) : null),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
