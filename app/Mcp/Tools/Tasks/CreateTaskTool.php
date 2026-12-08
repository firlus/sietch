<?php

namespace App\Mcp\Tools\Tasks;

use App\Actions\Tasks\CreateTask;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('tasks_create')]
#[Description('Create a task. Only title is required; it lands in the inbox unless project_id is given. Subtasks inherit the parent\'s project.')]
class CreateTaskTool extends SietchTool
{
    use TaskFieldsSchema;

    public function handle(Request $request, CreateTask $createTask): Response
    {
        $user = $this->user($request);
        $input = $this->resolveTagArgument($user, $this->resolveProjectArgument($user, $request->all()));
        if (! empty($input['parent_id'])) {
            $input['parent_id'] = $this->findTask($user, $input['parent_id'])->id;
        }

        $task = $createTask->handle($this->actor($request), $input);

        return $this->json($this->presentTask($task));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->description('Short, actionable title.')->required(),
            ...$this->taskFields($schema),
        ];
    }
}
