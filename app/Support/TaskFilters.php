<?php

namespace App\Support;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * One filter language for task lists, used by the views, the board and the
 * MCP `tasks_list` tool.
 *
 * Supported keys:
 * - project: project ID; include_subprojects: bool (default true)
 * - inbox: true = tasks without a project
 * - status: "open" (default), "closed", "all" or a list of statuses
 * - priority: list of priorities
 * - tags: list of tag IDs (a task must carry all of them)
 * - due: "overdue", "today" (today + overdue), "week", "upcoming" (next 14 days), "none", "any"
 * - due_before / due_after: Y-m-d (inclusive)
 * - search: text in title or description, or a task key like "TSK-12"
 * - parent: task ID (its subtasks); top_level: bool (only tasks without parent)
 * - sort: "position" (default), "due", "priority", "created", "updated"
 */
final class TaskFilters
{
    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Task>
     */
    public static function query(User $user, array $filters): Builder
    {
        $query = Task::query()->ownedBy($user);
        $today = Carbon::today();

        if (! empty($filters['project'])) {
            $query->inProject((string) $filters['project'], filter_var($filters['include_subprojects'] ?? true, FILTER_VALIDATE_BOOL));
        }
        if (filter_var($filters['inbox'] ?? false, FILTER_VALIDATE_BOOL)) {
            $query->whereNull('project_id');
        }

        $status = $filters['status'] ?? 'open';
        match (true) {
            $status === 'open' => $query->open(),
            $status === 'closed' => $query->whereIn('status', [TaskStatus::Done->value, TaskStatus::Canceled->value]),
            $status === 'all' => null,
            default => $query->whereIn('status', array_intersect(Arr::wrap(is_string($status) ? explode(',', $status) : $status), TaskStatus::values())),
        };

        if (! empty($filters['priority'])) {
            $priorities = is_string($filters['priority']) ? explode(',', $filters['priority']) : $filters['priority'];
            $query->whereIn('priority', array_intersect($priorities, TaskPriority::values()));
        }
        if (! empty($filters['tags'])) {
            $query->withAllTags(is_string($filters['tags']) ? explode(',', $filters['tags']) : $filters['tags']);
        }

        match ($filters['due'] ?? null) {
            'overdue' => $query->whereDate('due_date', '<', $today),
            'today' => $query->whereDate('due_date', '<=', $today),
            'week' => $query->whereDate('due_date', '<=', $today->copy()->endOfWeek()),
            'upcoming' => $query->whereDate('due_date', '>=', $today)->whereDate('due_date', '<=', $today->copy()->addDays(14)),
            'none' => $query->whereNull('due_date'),
            'any' => $query->whereNotNull('due_date'),
            default => null,
        };
        if (! empty($filters['due_before'])) {
            $query->whereDate('due_date', '<=', $filters['due_before']);
        }
        if (! empty($filters['due_after'])) {
            $query->whereDate('due_date', '>=', $filters['due_after']);
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            if (preg_match('/^(?:'.Task::KEY_PREFIX.'-|#)(\d+)$/i', $search, $matches)) {
                $query->where('number', (int) $matches[1]);
            } else {
                $query->where(fn (Builder $inner) => $inner->whereLike('title', "%{$search}%")->orWhereLike('description', "%{$search}%"));
            }
        }

        if (! empty($filters['parent'])) {
            $query->where('parent_id', $filters['parent']);
        } elseif (filter_var($filters['top_level'] ?? false, FILTER_VALIDATE_BOOL)) {
            $query->whereNull('parent_id');
        }

        match ($filters['sort'] ?? 'position') {
            'due' => $query->orderByRaw('due_date is null')->orderBy('due_date')->orderByRaw('due_time is null')->orderBy('due_time'),
            'priority' => $query->orderByRaw(self::priorityOrder()),
            'created' => $query->latest(),
            'updated' => $query->latest('updated_at'),
            default => null,
        };

        return $query->orderBy('position');
    }

    /**
     * Eager loads every task list needs, so rows render without N+1 queries.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public static function withListData(Builder $query): Builder
    {
        return $query
            ->with('tags:id')
            ->withCount([
                'subtasks',
                'subtasks as subtask_done_count' => fn (Builder $subtasks) => $subtasks->where('status', TaskStatus::Done->value),
                'comments',
            ]);
    }

    private static function priorityOrder(): string
    {
        $cases = collect(TaskPriority::cases())->map(fn (TaskPriority $priority) => "when '{$priority->value}' then {$priority->weight()}")->implode(' ');

        return "case priority {$cases} end";
    }
}
