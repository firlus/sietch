<?php

namespace App\Support;

use App\Enums\TaskLayout;
use App\Events\EntityChanged;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\CommentResource;
use App\Http\Resources\TaskResource;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\LiveProp;

/**
 * Builds the props of every task view: global views and project views share
 * one page component, one filter language and one live-update mechanism.
 */
final class TaskListPage
{
    /**
     * Query parameters that are passed through to TaskFilters.
     */
    private const FILTER_KEYS = ['status', 'priority', 'tags', 'due', 'q'];

    /**
     * @param  array<string, mixed>  $scope  Fixed filters of the view (e.g. due=today).
     * @return array<string, mixed>
     */
    public static function props(Request $request, string $view, array $scope, ?Project $project = null): array
    {
        $user = $request->user();
        $filters = self::filtersFromRequest($request);
        $channel = $project ? new PrivateChannel('projects.'.$project->id) : new PrivateChannel('users.'.$user->id);

        $query = [...$scope, ...$filters];
        $layout = self::layout($request, $project);
        if ($project) {
            $query['project'] = $project->id;
            $query['include_subprojects'] = $request->boolean('subprojects', true);
        }

        return [
            'view' => $view,
            'filters' => $filters,
            'layout' => $layout,
            'group' => in_array($request->query('group'), ['status', 'priority', 'due', 'project', 'none'], true) ? $request->query('group') : null,
            'includeSubprojects' => $request->boolean('subprojects', true),
            'tasks' => Inertia::live(
                fn () => self::tasks($user, $query, $layout === 'board'),
                on: EntityChanged::NAME,
                channel: $channel,
                throttle: 250,
            ),
            'openTask' => self::openTaskProp($request),
        ];
    }

    /**
     * `?layout=` wins, then the project's own setting, then the user's default.
     */
    public static function layout(Request $request, ?Project $project = null): string
    {
        $requested = TaskLayout::tryFrom((string) $request->query('layout'));

        return ($requested ?? TaskLayout::tryFrom((string) $project?->task_layout) ?? TaskLayout::tryFrom((string) $request->user()->task_layout) ?? TaskLayout::List)->value;
    }

    /**
     * The detail panel of the task in `?open=`, kept live on the user's channel.
     */
    public static function openTaskProp(Request $request): LiveProp
    {
        $user = $request->user();

        return Inertia::live(
            fn () => self::openTask($user, $request->query('open')),
            on: EntityChanged::NAME,
            channel: new PrivateChannel('users.'.$user->id),
            throttle: 250,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function filtersFromRequest(Request $request): array
    {
        $filters = [];
        foreach (self::FILTER_KEYS as $key) {
            $value = $request->query($key);
            if (is_string($value) && $value !== '') {
                $filters[$key === 'q' ? 'search' : $key] = $value;
            }
        }

        return $filters;
    }

    /**
     * Top-level tasks of a list; the board also shows closed tasks so the
     * done and canceled columns are not empty.
     *
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    public static function tasks(User $user, array $query, bool $board = false): array
    {
        if ($board && ! isset($query['status'])) {
            $query['status'] = 'all';
        }
        if (! isset($query['due']) && ! isset($query['search'])) {
            $query['top_level'] = true;
        }

        $tasks = TaskFilters::withListData(TaskFilters::query($user, $query))
            ->when($board, fn ($builder) => $builder->where(fn ($inner) => $inner->whereNull('completed_at')->orWhere('completed_at', '>=', now()->subDays(14))))
            ->limit(1000)
            ->get();

        return TaskResource::collection($tasks)->resolve();
    }

    /**
     * Everything the detail panel shows for one task.
     *
     * @return array<string, mixed>|null
     */
    public static function openTask(User $user, mixed $reference): ?array
    {
        if (! is_string($reference) || $reference === '') {
            return null;
        }

        $task = TaskFilters::withListData(Task::query()->ownedBy($user)->whereReference($reference))
            ->with(['comments', 'activities', 'parent:id,title'])
            ->first();

        if ($task === null) {
            return null;
        }

        $subtasks = TaskFilters::withListData(Task::query()->where('parent_id', $task->id))->orderBy('position')->get();

        return [
            'task' => TaskResource::make($task)->resolve(),
            'parent' => $task->parent ? ['id' => $task->parent->id, 'title' => $task->parent->title] : null,
            'subtasks' => TaskResource::collection($subtasks)->resolve(),
            'comments' => CommentResource::collection($task->comments)->resolve(),
            'activities' => ActivityResource::collection($task->activities)->resolve(),
            'links' => $task->linkedEntities($user),
            'mentions' => MentionMap::for($user, $task->description, ...$task->comments->pluck('body')->all()),
        ];
    }
}
