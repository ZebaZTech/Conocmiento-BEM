<?php

namespace App\Http\Resources\Api\V2;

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
class TareaResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $completados = (int) ($this->completed_cycles ?? 0);
        $estimados = (int) ($this->estimated_cycles ?? 0);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'notes' => $this->notes,
            'status' => $this->status,
            'category' => $this->category ? new CategoriaResource($this->category) : null,
            'progress' => [
                'completed' => $completados,
                'estimated' => $estimados,
                'percentage' => $estimados > 0
                    ? min(100, round($completados / $estimados * 100, 1))
                    : 0,
            ],
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
