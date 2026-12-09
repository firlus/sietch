<?php

namespace App\Http\Resources;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Project
 */
class ProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'name' => $this->name,
            'emoji' => $this->emoji,
            'color' => $this->color,
            'include_subproject_docs' => (bool) $this->include_subproject_docs,
            'position' => $this->position,
            'archived_at' => $this->archived_at?->toIso8601String(),
            'open_task_count' => (int) ($this->open_task_count ?? 0),
        ];
    }
}
