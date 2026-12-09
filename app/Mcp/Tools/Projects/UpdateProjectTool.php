<?php

namespace App\Mcp\Tools\Projects;

use App\Actions\Projects\ArchiveProject;
use App\Actions\Projects\MoveProject;
use App\Actions\Projects\UpdateProject;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('projects_update')]
#[Description('Rename a project, change emoji, color or default task layout (list/board), move it under another parent (parent_id null = top level), or archive/unarchive it.')]
#[IsIdempotent]
class UpdateProjectTool extends SietchTool
{
    public function handle(Request $request, UpdateProject $updateProject, MoveProject $moveProject, ArchiveProject $archiveProject): Response
    {
        $user = $this->user($request);
        $actor = $this->actor($request);
        $project = $this->findProject($user, $request->get('project'));

        $fields = Arr::only($request->all(), ['name', 'emoji', 'color', 'task_layout']);
        if ($fields !== []) {
            $updateProject->handle($actor, $project, $fields);
        }
        if (array_key_exists('parent_id', $request->all())) {
            $parent = $request->get('parent_id');
            $moveProject->handle($actor, $project, $parent ? $this->findProject($user, $parent)->id : null);
        }
        if ($request->get('archived') !== null) {
            $archiveProject->handle($actor, $project, (bool) $request->get('archived'));
        }

        $project->refresh();

        return $this->json(['id' => $project->id, 'name' => $project->name, 'parent_id' => $project->parent_id, 'emoji' => $project->emoji, 'color' => $project->color, 'task_layout' => $project->task_layout, 'archived' => $project->archived_at !== null]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Project ID or exact name.')->required(),
            'name' => $schema->string(),
            'emoji' => $schema->string()->nullable(),
            'color' => $schema->string(),
            'task_layout' => $schema->string()->enum(['list', 'board'])->description('Default task view of this project; null follows the user setting.')->nullable(),
            'parent_id' => $schema->string()->description('New parent project ID or name; null moves it to the top level.')->nullable(),
            'archived' => $schema->boolean(),
        ];
    }
}
