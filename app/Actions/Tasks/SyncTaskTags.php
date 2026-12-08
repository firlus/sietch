<?php

namespace App\Actions\Tasks;

use App\Models\Tag;
use App\Models\Task;
use Illuminate\Validation\ValidationException;

class SyncTaskTags
{
    /**
     * Replace the task's tags. Project tags are only allowed inside their
     * project's subtree; global tags everywhere.
     *
     * @param  array<int, string>  $tagIds
     * @return array{attached: array<int, string>, detached: array<int, string>}
     */
    public function handle(Task $task, array $tagIds): array
    {
        $tagIds = array_values(array_unique($tagIds));
        $usable = Tag::query()->ownedBy($task->user_id)->usableIn($task->project_id)->whereIn('id', $tagIds)->pluck('id')->all();
        $unusable = array_diff($tagIds, $usable);

        if ($unusable !== []) {
            throw ValidationException::withMessages(['tag_ids' => 'Mindestens ein Label gehört zu einem anderen Projekt und passt nicht zu dieser Aufgabe.']);
        }

        $result = $task->tags()->sync($usable);

        return ['attached' => $result['attached'], 'detached' => $result['detached']];
    }

    /**
     * Drop project tags that no longer fit after the task moved to another project.
     *
     * @return array<int, string> IDs of removed tags
     */
    public function dropUnusable(Task $task): array
    {
        $usable = Tag::query()->ownedBy($task->user_id)->usableIn($task->project_id)->pluck('id')->all();
        $current = $task->tags()->pluck('tags.id')->all();
        $remove = array_values(array_diff($current, $usable));

        if ($remove !== []) {
            $task->tags()->detach($remove);
        }

        return $remove;
    }
}
