<?php

namespace App\Actions\Tasks;

use App\Models\Task;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\DB;

class RestoreTask
{
    /**
     * Bring a trashed task back, together with the subtasks trashed with it.
     */
    public function handle(Actor $actor, Task $task): Task
    {
        DB::transaction(function () use ($actor, $task) {
            $deletedAt = $task->deleted_at;
            $ids = DeleteTask::subtreeIds($task, withTrashed: true);

            Task::withTrashed()->whereIn('id', $ids)->where('deleted_at', $deletedAt)->update(['deleted_at' => null]);
            $task->recordActivity($actor, 'restored');
        });

        $task->refresh();
        LiveUpdates::publish($actor->user->id, 'task', $task->id, 'restored', [$task->project_id], $task->tags()->pluck('tags.id')->all());

        return $task;
    }
}
