<?php

namespace App\Http\Resources;

use App\Models\Task;
use App\Support\Recurrence;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Task
 */
class TaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'key' => $this->key,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status->value,
            'priority' => $this->priority->value,
            'project_id' => $this->project_id,
            'parent_id' => $this->parent_id,
            'due_date' => $this->due_date?->format('Y-m-d'),
            'due_time' => $this->due_time ? substr($this->due_time, 0, 5) : null,
            'start_date' => $this->start_date?->format('Y-m-d'),
            'duration_minutes' => $this->duration_minutes,
            'recurrence_rule' => $this->recurrence_rule,
            'recurrence_label' => Recurrence::describe($this->recurrence_rule),
            'recurrence_mode' => $this->recurrence_mode->value,
            'position' => $this->position,
            'tag_ids' => $this->whenLoaded('tags', fn () => $this->tags->pluck('id')->values()->all(), []),
            'subtask_count' => (int) ($this->subtasks_count ?? 0),
            'subtask_done_count' => (int) ($this->subtask_done_count ?? 0),
            'comment_count' => (int) ($this->comments_count ?? 0),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
