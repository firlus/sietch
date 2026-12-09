<?php

namespace App\Actions\Tasks;

use App\Actions\Links\SyncMentions;
use App\Actions\Tags\SyncTags;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use App\Support\Actor;
use App\Support\LiveUpdates;
use App\Support\Mentions;
use App\Support\Recurrence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UpdateTask
{
    /**
     * Fields whose changes are recorded in the task's history.
     */
    private const TRACKED = ['title', 'description', 'status', 'priority', 'project_id', 'parent_id', 'due_date', 'due_time', 'start_date', 'duration_minutes', 'recurrence_rule', 'recurrence_mode'];

    public function __construct(private SyncTags $syncTags, private SyncMentions $syncMentions) {}

    /**
     * Change any task properties. Completing a recurring task moves it to its
     * next due date instead of closing it.
     *
     * @param  array<string, mixed>  $input
     * @return array{task: Task, next_due_date: string|null}
     */
    public function handle(Actor $actor, Task $task, array $input): array
    {
        $data = Validator::make($input, TaskRules::update($actor->user))->validate();
        $tagIds = array_key_exists('tag_ids', $data) ? $data['tag_ids'] : null;
        unset($data['tag_ids']);

        if (array_key_exists('description', $data)) {
            $data['description'] = Mentions::normalize($actor->user, $data['description']);
        }
        if (! empty($data['recurrence_rule'])) {
            $data['recurrence_rule'] = Recurrence::normalize($data['recurrence_rule']);
        }
        if (array_key_exists('parent_id', $data)) {
            $this->guardParent($task, $data['parent_id']);
            if ($data['parent_id'] !== null && ! array_key_exists('project_id', $data)) {
                $data['project_id'] = Task::query()->whereKey($data['parent_id'])->value('project_id');
            }
        }

        $before = $this->snapshot($task);
        $beforeTagIds = $task->tags()->pluck('tags.id')->all();
        $nextDueDate = null;

        DB::transaction(function () use ($actor, $task, $data, $tagIds, $before, $beforeTagIds, &$nextDueDate) {
            $task->fill($data);
            $this->applyStatusTimestamps($task, $before['status']);

            if ($task->status === TaskStatus::Done && $before['status'] !== TaskStatus::Done->value && $task->isRecurring()) {
                $nextDueDate = $this->advanceRecurrence($actor, $task, TaskStatus::from($before['status']));
            }

            $task->save();

            if ($task->wasChanged('project_id')) {
                $this->moveSubtasks($task);
                $this->syncTags->dropUnusable($task);
            }
            if ($tagIds !== null) {
                $this->syncTags->handle($task, $tagIds);
            }
            if (array_key_exists('description', $data)) {
                $this->syncMentions->handle($actor, $task, 'description', $task->description);
            }

            $changes = $this->diff($before, $this->snapshot($task));
            $afterTagIds = $task->tags()->pluck('tags.id')->all();
            if (array_diff($beforeTagIds, $afterTagIds) !== [] || array_diff($afterTagIds, $beforeTagIds) !== []) {
                $changes['tags'] = ['from' => self::tagNames($beforeTagIds), 'to' => self::tagNames($afterTagIds)];
            }
            if ($changes !== [] && $nextDueDate === null) {
                $event = isset($changes['status']) && $task->status === TaskStatus::Done ? 'completed' : 'updated';
                $task->recordActivity($actor, $event, $changes);
            }
        });

        $afterTagIds = $task->tags()->pluck('tags.id')->all();
        LiveUpdates::publish($actor->user->id, 'task', $task->id, 'updated', [$before['project_id'], $task->project_id], [...$beforeTagIds, ...$afterTagIds]);

        return ['task' => $task, 'next_due_date' => $nextDueDate];
    }

    private function guardParent(Task $task, ?string $parentId): void
    {
        if ($parentId === null) {
            return;
        }

        $cursor = $parentId;
        $guard = 0;
        while ($cursor !== null && $guard++ < 100) {
            if ($cursor === $task->id) {
                throw ValidationException::withMessages(['parent_id' => 'Eine Aufgabe kann nicht Unteraufgabe von sich selbst oder einer ihrer Unteraufgaben sein.']);
            }
            $cursor = Task::query()->whereKey($cursor)->value('parent_id');
        }
    }

    private function applyStatusTimestamps(Task $task, string $previousStatus): void
    {
        if ($task->status->value === $previousStatus) {
            return;
        }

        $task->completed_at = $task->status === TaskStatus::Done ? now() : null;
        $task->canceled_at = $task->status === TaskStatus::Canceled ? now() : null;
    }

    /**
     * Keep the task open, move its dates to the next occurrence and reopen its subtasks.
     */
    private function advanceRecurrence(Actor $actor, Task $task, TaskStatus $previousStatus): ?string
    {
        $next = Recurrence::nextDate($task->recurrence_rule, $task->recurrence_mode, $task->due_date, now());

        if ($next === null) {
            return null;
        }

        $previousDue = $task->due_date;
        if ($task->start_date !== null && $previousDue !== null) {
            $task->start_date = $next->copy()->subDays((int) Carbon::parse($task->start_date)->diffInDays($previousDue));
        }
        $task->due_date = $next;
        $task->status = $previousStatus->isClosed() ? TaskStatus::Todo : $previousStatus;
        $task->completed_at = null;

        Task::query()->where('parent_id', $task->id)->update(['status' => TaskStatus::Todo->value, 'completed_at' => null, 'canceled_at' => null]);

        $task->recordActivity($actor, 'completed_occurrence', [
            'due_date' => ['from' => $previousDue?->format('Y-m-d'), 'to' => $next->format('Y-m-d')],
        ]);

        return $next->format('Y-m-d');
    }

    /**
     * Subtasks always live in their parent's project.
     */
    private function moveSubtasks(Task $task): void
    {
        $parentIds = [$task->id];
        while ($parentIds !== []) {
            Task::query()->whereIn('parent_id', $parentIds)->update(['project_id' => $task->project_id]);
            $parentIds = Task::query()->whereIn('parent_id', $parentIds)->pluck('id')->all();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Task $task): array
    {
        $values = [];
        foreach (self::TRACKED as $field) {
            $value = $task->getAttribute($field);
            $values[$field] = match (true) {
                $value instanceof \BackedEnum => $value->value,
                $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
                default => $value,
            };
        }
        if (is_string($values['due_time'])) {
            $values['due_time'] = substr($values['due_time'], 0, 5);
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function diff(array $before, array $after): array
    {
        $changes = [];
        foreach (self::TRACKED as $field) {
            if ($before[$field] == $after[$field]) {
                continue;
            }
            $changes[$field] = match ($field) {
                'description' => ['from' => null, 'to' => null],
                'project_id' => ['from' => $this->projectName($before[$field]), 'to' => $this->projectName($after[$field])],
                'parent_id' => ['from' => $this->taskKey($before[$field]), 'to' => $this->taskKey($after[$field])],
                default => ['from' => $before[$field], 'to' => $after[$field]],
            };
        }

        return $changes;
    }

    private function projectName(?string $projectId): ?string
    {
        return $projectId ? Project::withTrashed()->whereKey($projectId)->value('name') : null;
    }

    private function taskKey(?string $taskId): ?string
    {
        $number = $taskId ? Task::withTrashed()->whereKey($taskId)->value('number') : null;

        return $number ? Task::KEY_PREFIX.'-'.$number : null;
    }

    /**
     * @param  array<int, string>  $tagIds
     * @return array<int, string>
     */
    public static function tagNames(array $tagIds): array
    {
        return Tag::query()->whereIn('id', $tagIds)->orderBy('name')->pluck('name')->all();
    }
}
