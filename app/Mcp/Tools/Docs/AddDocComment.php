<?php

namespace App\Mcp\Tools\Docs;

use App\Actions\Comments\AddComment;
use App\Http\Resources\CommentResource;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('doc_comments_add')]
#[Description('Add a markdown comment to a doc. The comment is shown as written by this agent.')]
class AddDocComment extends SietchTool
{
    public function handle(Request $request, AddComment $addComment): Response
    {
        $doc = $this->findDoc($this->user($request), $request->get('doc'));
        $comment = $addComment->handle($this->actor($request), $doc, ['body' => $request->get('body')]);

        return $this->json(CommentResource::make($comment)->resolve());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'doc' => $schema->string()->description('Doc ULID or exact title.')->required(),
            'body' => $schema->string()->description('Markdown text.')->required(),
        ];
    }
}
