<?php

namespace App\Actions\Tasks;

use App\Actions\Links\SyncMentions;
use App\Actions\Tags\SyncTags;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use App\Support\Actor;
use App\Support\LiveUpdates;
use App\Support\Mentions;
use App\Support\Recurrence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CreateTask
{
    public function __construct(private SyncTags $syncTags, private SyncMentions $syncMentions) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(Actor $actor, array $input): Task
    {
        $data = Validator::make($input, TaskRules::create($actor->user))->validate();
        $tagIds = $data['tag_ids'] ?? [];
        unset($data['tag_ids']);

        if (isset($data['description'])) {
            $data['description'] = Mentions::normalize($actor->user, $data['description']);
        }
        if (! empty($data['recurrence_rule'])) {
            $data['recurrence_rule'] = Recurrence::normalize($data['recurrence_rule']);
        }

        if (! empty($data['parent_id']) && ! array_key_exists('project_id', $data)) {
            $data['project_id'] = Task::query()->whereKey($data['parent_id'])->value('project_id');
        }

        $status = TaskStatus::tryFrom($data['status'] ?? '') ?? TaskStatus::Todo;
        $data['completed_at'] = $status === TaskStatus::Done ? now() : null;
        $data['canceled_at'] = $status === TaskStatus::Canceled ? now() : null;

        $task = DB::transaction(function () use ($actor, $data, $tagIds) {
            User::query()->whereKey($actor->user->id)->lockForUpdate()->first();

            $task = new Task($data);
            $task->user()->associate($actor->user);
            $task->number = (int) Task::withTrashed()->where('user_id', $actor->user->id)->max('number') + 1;
            $task->position = $data['position'] ?? $this->nextPosition($actor->user->id);
            $task->save();

            $this->syncTags->handle($task, $tagIds);
            $this->syncMentions->handle($actor, $task, 'description', $task->description);
            $task->recordActivity($actor, 'created');

            return $task;
        });

        LiveUpdates::publish($actor->user->id, 'task', $task->id, 'created', [$task->project_id], $tagIds);

        return $task;
    }

    private function nextPosition(int $userId): float
    {
        return (float) Task::query()->where('user_id', $userId)->max('position') + 1;
    }
}
