<?php

namespace App\Mcp\Tools\Projects;

use App\Actions\Projects\CreateProject;
use App\Enums\LabelColor;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('projects_create')]
#[Description('Create a project, optionally inside a parent project.')]
class CreateProjectTool extends SietchTool
{
    public function handle(Request $request, CreateProject $createProject): Response
    {
        $user = $this->user($request);
        $input = $this->resolveProjectArgument($user, $request->all(), 'parent_id');
        $project = $createProject->handle($this->actor($request), $input);

        return $this->json(['id' => $project->id, 'name' => $project->name, 'parent_id' => $project->parent_id, 'emoji' => $project->emoji, 'color' => $project->color, 'task_layout' => $project->task_layout]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->required(),
            'parent_id' => $schema->string()->description('Parent project ID or exact name. Omit for a top-level project.'),
            'emoji' => $schema->string()->description('Optional single emoji shown before the name.'),
            'color' => $schema->string()->description('One of '.implode(', ', LabelColor::values()).' or a hex color like #3b82f6.'),
            'task_layout' => $schema->string()->enum(['list', 'board'])->description('Default task view of this project; omit to follow the user setting.'),
        ];
    }
}
