<?php

namespace App\Mcp\Tools\Tasks;

use App\Actions\Tasks\UpdateTask;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('tasks_update')]
#[Description('Change any task fields. Only the given fields change; pass null to clear a field. Setting status "done" on a recurring task moves it to its next date.')]
#[IsIdempotent]
class UpdateTaskTool extends SietchTool
{
    use TaskFieldsSchema;

    public function handle(Request $request, UpdateTask $updateTask): Response
    {
        $user = $this->user($request);
        $task = $this->findTask($user, $request->get('task'));
        $input = $this->resolveTagArgument($user, $this->resolveProjectArgument($user, Arr::except($request->all(), ['task'])));
        if (! empty($input['parent_id'])) {
            $input['parent_id'] = $this->findTask($user, $input['parent_id'])->id;
        }

        $result = $updateTask->handle($this->actor($request), $task, $input);

        return $this->json([...$this->presentTask($result['task']), 'next_due_date' => $result['next_due_date']]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task ULID or key like TSK-12.')->required(),
            'title' => $schema->string(),
            ...$this->taskFields($schema),
        ];
    }
}
