<?php

namespace App\Http\Resources;

use App\Models\Activity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Activity
 */
class ActivityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event' => $this->event,
            'changes' => $this->changes,
            'actor' => ['type' => $this->actor_type->value, 'name' => $this->actor_name],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
