<?php

namespace App\Mcp\Tools\Projects;

use App\Enums\TaskStatus;
use App\Mcp\Tools\ProjectPaths;
use App\Mcp\Tools\SietchTool;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('projects_list')]
#[Description('List all projects as a flat list with parent_id and full path. Projects nest without limit; open_tasks counts tasks directly in the project, open_tasks_total includes subprojects.')]
#[IsReadOnly]
class ListProjects extends SietchTool
{
    public function handle(Request $request): Response
    {
        $user = $this->user($request);
        $paths = ProjectPaths::for($user->id);
        $projects = Project::query()->ownedBy($user)
            ->when(! $request->get('include_archived'), fn ($query) => $query->whereNull('archived_at'))
            ->withCount(['tasks as open_tasks' => fn ($query) => $query->whereIn('status', TaskStatus::openValues())])
            ->orderBy('position')->get();

        return $this->json(['projects' => $projects->map(fn (Project $project) => [
            'id' => $project->id,
            'name' => $project->name,
            'path' => $paths[$project->id] ?? $project->name,
            'parent_id' => $project->parent_id,
            'emoji' => $project->emoji,
            'color' => $project->color,
            'task_layout' => $project->task_layout,
            'archived' => $project->archived_at !== null,
            'open_tasks' => $project->open_tasks,
            'open_tasks_total' => Task::query()->inProject($project)->open()->count(),
        ])->all()]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'include_archived' => $schema->boolean()->description('Default false.'),
        ];
    }
}
