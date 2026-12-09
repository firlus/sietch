<?php

namespace App\Mcp\Tools\Mails;

use App\Actions\Comments\AddComment;
use App\Http\Resources\CommentResource;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('mail_comments_add')]
#[Description('Add an internal markdown comment to a mail (never sent). The comment is shown as written by this agent.')]
class AddMailComment extends SietchTool
{
    public function handle(Request $request, AddComment $addComment): Response
    {
        $mail = $this->findMail($this->user($request), $request->get('mail'));
        $comment = $addComment->handle($this->actor($request), $mail, ['body' => $request->get('body')]);

        return $this->json(CommentResource::make($comment)->resolve());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mail' => $schema->string()->description('Mail ULID.')->required(),
            'body' => $schema->string()->description('Markdown text.')->required(),
        ];
    }
}
