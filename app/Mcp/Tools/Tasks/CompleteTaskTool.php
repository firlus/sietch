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

#[Name('tasks_complete')]
#[Description('Mark one or more tasks as done. Recurring tasks move to their next due date instead.')]
class CompleteTaskTool extends SietchTool
{
    public function handle(Request $request, UpdateTask $updateTask): Response
    {
        $user = $this->user($request);
        $actor = $this->actor($request);

        $results = collect((array) $request->get('tasks'))->map(function ($reference) use ($user, $actor, $updateTask) {
            $result = $updateTask->handle($actor, $this->findTask($user, $reference), ['status' => TaskStatus::Done->value]);

            return ['key' => $result['task']->key, 'title' => $result['task']->title, 'status' => $result['task']->status->value, 'next_due_date' => $result['next_due_date']];
        });

        return $this->json(['completed' => $results->all()]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tasks' => $schema->array()->items($schema->string())->description('Task ULIDs or keys like TSK-12.')->required(),
        ];
    }
}
