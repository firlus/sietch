<?php

namespace App\Mcp\Tools\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Mcp\Tools\SietchTool;
use App\Support\TaskFilters;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tasks_list')]
#[Description('List and filter tasks. Without filters it returns open tasks. A project filter includes all subprojects unless include_subprojects is false.')]
#[IsReadOnly]
class ListTasks extends SietchTool
{
    public function handle(Request $request): Response
    {
        $user = $this->user($request);
        $filters = $request->all();

        if (! empty($filters['project'])) {
            $filters['project'] = $this->findProject($user, $filters['project'])->id;
        }
        if (! empty($filters['tags'])) {
            $filters['tags'] = array_map(fn ($tag) => $this->findTag($user, $tag)->id, (array) $filters['tags']);
        }
        if (! empty($filters['parent'])) {
            $filters['parent'] = $this->findTask($user, $filters['parent'])->id;
        }

        $limit = min(max((int) ($filters['limit'] ?? 100), 1), 500);
        $tasks = TaskFilters::query($user, $filters)->limit($limit)->get();

        return $this->json([
            'count' => $tasks->count(),
            'tasks' => $tasks->map(fn ($task) => $this->presentTask($task))->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Project ID or exact name.'),
            'include_subprojects' => $schema->boolean()->description('Default true.'),
            'inbox' => $schema->boolean()->description('Only tasks without a project.'),
            'status' => $schema->string()->description('"open" (default), "closed", "all", or comma-separated statuses: '.implode(', ', TaskStatus::values()).'.'),
            'priority' => $schema->string()->description('Comma-separated priorities: '.implode(', ', TaskPriority::values()).'.'),
            'tags' => $schema->array()->items($schema->string())->description('Tag IDs or names; tasks must carry all of them.'),
            'due' => $schema->string()->enum(['overdue', 'today', 'week', 'upcoming', 'none', 'any'])->description('"today" includes overdue tasks; "upcoming" = next 14 days.'),
            'due_before' => $schema->string()->description('YYYY-MM-DD, inclusive.'),
            'due_after' => $schema->string()->description('YYYY-MM-DD, inclusive.'),
            'search' => $schema->string()->description('Text in title or description, or a key like TSK-12.'),
            'parent' => $schema->string()->description('Only subtasks of this task.'),
            'top_level' => $schema->boolean()->description('Only tasks without a parent task.'),
            'sort' => $schema->string()->enum(['position', 'due', 'priority', 'created', 'updated']),
            'limit' => $schema->integer()->description('Default 100, max 500.'),
        ];
    }
}
