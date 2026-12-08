<?php

namespace App\Mcp\Tools\Tasks;

use App\Actions\Tasks\UpdateTask;
use App\Enums\TaskStatus;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('tasks_reopen')]
#[Description('Reopen a done or canceled task (status becomes todo).')]
class ReopenTaskTool extends SietchTool
{
    public function handle(Request $request, UpdateTask $updateTask): Response
    {
        $user = $this->user($request);
        $result = $updateTask->handle($this->actor($request), $this->findTask($user, $request->get('task')), ['status' => TaskStatus::Todo->value]);

        return $this->json($this->presentTask($result['task']));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task ULID or key like TSK-12.')->required(),
        ];
    }
}
