<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * @property-read User $resource
 * @property int $id
 * @property string $name
 * @property string $email
 * @property bool $is_admin
 * @property Plan|null $plan
 * @property Carbon|null $created_at
 */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->is_admin ? 'admin' : 'usuario',
            'plan' => $this->plan?->name,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
