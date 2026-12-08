<?php

namespace App\Mcp\Tools\Tasks;

use App\Actions\Tasks\RestoreTask;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('tasks_restore')]
#[Description('Restore a task from the trash, together with the subtasks deleted with it.')]
class RestoreTaskTool extends SietchTool
{
    public function handle(Request $request, RestoreTask $restoreTask): Response
    {
        $task = $this->findTask($this->user($request), $request->get('task'), withTrashed: true);
        if (! $task->trashed()) {
            throw ValidationException::withMessages(['task' => "{$task->key} liegt nicht im Papierkorb."]);
        }

        return $this->json($this->presentTask($restoreTask->handle($this->actor($request), $task)));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task ULID or key like TSK-12.')->required(),
        ];
    }
}
