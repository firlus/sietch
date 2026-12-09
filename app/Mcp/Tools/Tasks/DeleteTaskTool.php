<?php

namespace App\Mcp\Tools\Tasks;

use App\Actions\Tasks\DeleteTask;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('tasks_delete')]
#[Description('Move a task and its subtasks to the trash. tasks_restore brings it back.')]
#[IsDestructive]
class DeleteTaskTool extends SietchTool
{
    public function handle(Request $request, DeleteTask $deleteTask): Response
    {
        $task = $this->findTask($this->user($request), $request->get('task'));
        $deleteTask->handle($this->actor($request), $task);

        return $this->json(['deleted' => $task->id, 'title' => $task->title]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task ULID or exact title.')->required(),
        ];
    }
}
