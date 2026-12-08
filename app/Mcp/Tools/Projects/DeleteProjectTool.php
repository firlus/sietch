<?php

namespace App\Mcp\Tools\Projects;

use App\Actions\Projects\DeleteProject;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('projects_delete')]
#[Description('Delete a project. mode "lift" (default) keeps the contents: subprojects, tasks and project labels move to the parent. mode "cascade" trashes the project with all subprojects and their tasks. Prefer archiving via projects_update when unsure.')]
#[IsDestructive]
class DeleteProjectTool extends SietchTool
{
    public function handle(Request $request, DeleteProject $deleteProject): Response
    {
        $project = $this->findProject($this->user($request), $request->get('project'));
        $mode = $request->get('mode') === DeleteProject::MODE_CASCADE ? DeleteProject::MODE_CASCADE : DeleteProject::MODE_LIFT;
        $deleteProject->handle($this->actor($request), $project, $mode);

        return $this->json(['deleted' => $project->name, 'mode' => $mode]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Project ID or exact name.')->required(),
            'mode' => $schema->string()->enum([DeleteProject::MODE_LIFT, DeleteProject::MODE_CASCADE]),
        ];
    }
}
