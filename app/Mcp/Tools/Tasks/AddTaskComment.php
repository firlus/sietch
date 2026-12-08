<?php

namespace App\Mcp\Tools\Tasks;

use App\Actions\Comments\AddComment;
use App\Http\Resources\CommentResource;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('task_comments_add')]
#[Description('Add a markdown comment to a task. The comment is shown as written by this agent.')]
class AddTaskComment extends SietchTool
{
    public function handle(Request $request, AddComment $addComment): Response
    {
        $task = $this->findTask($this->user($request), $request->get('task'));
        $comment = $addComment->handle($this->actor($request), $task, ['body' => $request->get('body')]);

        return $this->json(CommentResource::make($comment)->resolve());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'task' => $schema->string()->description('Task ULID or key like TSK-12.')->required(),
            'body' => $schema->string()->description('Markdown text.')->required(),
        ];
    }
}
