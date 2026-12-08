<?php

namespace App\Actions\Tasks;

use App\Models\Task;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\DB;

class DeleteTask
{
    /**
     * Move the task and all of its subtasks to the trash. RestoreTask undoes this.
     */
    public function handle(Actor $actor, Task $task): void
    {
        $tagIds = $task->tags()->pluck('tags.id')->all();

        DB::transaction(function () use ($actor, $task) {
            $deletedAt = now();
            $ids = self::subtreeIds($task);

            Task::query()->whereIn('id', $ids)->update(['deleted_at' => $deletedAt]);
            $task->recordActivity($actor, 'deleted');
        });

        LiveUpdates::publish($actor->user->id, 'task', $task->id, 'deleted', [$task->project_id], $tagIds);
    }

    /**
     * IDs of the task and all nested subtasks.
     *
     * @return array<int, string>
     */
    public static function subtreeIds(Task $task, bool $withTrashed = false): array
    {
        $ids = [$task->id];
        $frontier = [$task->id];

        while ($frontier !== []) {
            $frontier = Task::query()->when($withTrashed, fn ($query) => $query->withTrashed())->whereIn('parent_id', $frontier)->pluck('id')->all();
            $ids = [...$ids, ...$frontier];
        }

        return $ids;
    }
}
