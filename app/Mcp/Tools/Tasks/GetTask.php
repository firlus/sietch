<?php

namespace App\Mcp\Tools\Tasks;

use App\Http\Resources\ActivityResource;
use App\Http\Resources\CommentResource;
use App\Mcp\Tools\SietchTool;
use App\Models\Task;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tasks_get')]
#[Description('Get one task with its description, subtasks, linked entities, comments and change history.')]
#[IsReadOnly]
class GetTask extends SietchTool
{
    public function handle(Request $request): Response
    {
        $user = $this->user($request);
        $task = $this->findTask($user, $request->get('task'));
        $task->load(['comments', 'activities']);

        return $this->json([
            ...$this->presentTask($task),
            'subtasks' => Task::query()->where('parent_id', $task->id)->orderBy('position')->get()->map(fn (Task $subtask) => $this->presentTask($subtask))->all(),
            'links' => $task->linkedEntities($user),
            'comments' => CommentResource::collection($task->comments)->resolve(),
            'history' => ActivityResource::collection($task->activities)->resolve(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task ULID or key like TSK-12.')->required(),
        ];
    }
}
