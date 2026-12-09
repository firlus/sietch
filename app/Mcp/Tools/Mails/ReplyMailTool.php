<?php

namespace App\Mcp\Tools\Mails;

use App\Actions\Mail\SendMail;
use App\Mcp\Tools\SietchTool;
use App\Support\MailDraft;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('mails_reply')]
#[Description('Reply to a mail right away (all: true answers everyone except the own addresses). body is Markdown; the original is quoted below it. The reply joins the conversation and the project of the original. Only send what the user asked for.')]
class ReplyMailTool extends SietchTool
{
    public function handle(Request $request, SendMail $sendMail): Response
    {
        $user = $this->user($request);
        $source = $this->findMail($user, $request->get('mail'));
        $draft = MailDraft::for($user, $source, $request->get('all') ? 'reply-all' : 'reply');
        $mail = $sendMail->handle($this->actor($request), [...$draft, 'body' => trim((string) $request->get('body')).$draft['body']], delay: false);

        return $this->json([...$this->presentMail($mail->refresh()), 'send_status' => $mail->send_status, 'send_error' => $mail->send_error]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mail' => $schema->string()->description('ULID of the mail to answer.')->required(),
            'body' => $schema->string()->description('Markdown.')->required(),
            'all' => $schema->boolean()->description('Reply to all recipients.'),
        ];
    }
}
