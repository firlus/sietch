<?php

namespace App\Mcp\Tools\Mails;

use App\Http\Resources\ActivityResource;
use App\Http\Resources\CommentResource;
use App\Mcp\Tools\SietchTool;
use App\Models\Mail;
use App\Models\MailAttachment;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('mails_get')]
#[Description('Get one mail with its text, attachments (metadata), the other mails of the conversation, linked entities, comments and history. include_html adds the raw HTML body.')]
#[IsReadOnly]
class GetMail extends SietchTool
{
    public function handle(Request $request): Response
    {
        $user = $this->user($request);
        $mail = $this->findMail($user, $request->get('mail'));
        $mail->load(['comments', 'activities', 'attachments', 'mailbox']);

        return $this->json([
            ...$this->presentMail($mail, withBody: true, withHtml: (bool) $request->get('include_html')),
            'attachments' => $mail->attachments->map(fn (MailAttachment $attachment) => ['filename' => $attachment->filename, 'mime_type' => $attachment->mime_type, 'size' => $attachment->size])->all(),
            'thread' => $mail->thread()->reject(fn (Mail $other) => $other->id === $mail->id)->map(fn (Mail $other) => ['id' => $other->id, 'subject' => $other->linkTitle(), 'from' => $other->from_email, 'date' => $other->date?->toIso8601String(), 'direction' => $other->direction])->values()->all(),
            'links' => $mail->linkedEntities($user),
            'comments' => CommentResource::collection($mail->comments)->resolve(),
            'history' => ActivityResource::collection($mail->activities)->resolve(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mail' => $schema->string()->description('Mail ULID.')->required(),
            'include_html' => $schema->boolean(),
        ];
    }
}
