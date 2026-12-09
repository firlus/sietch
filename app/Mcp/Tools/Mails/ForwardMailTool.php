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

#[Name('mails_forward')]
#[Description('Forward a mail with its attachments right away. body (Markdown) goes above the forwarded message. Only send what the user asked for.')]
class ForwardMailTool extends SietchTool
{
    public function handle(Request $request, SendMail $sendMail): Response
    {
        $user = $this->user($request);
        $source = $this->findMail($user, $request->get('mail'));
        $draft = MailDraft::for($user, $source, 'forward');
        $mail = $sendMail->handle($this->actor($request), [...$draft, 'to' => (array) $request->get('to'), 'body' => trim((string) $request->get('body')).$draft['body']], delay: false);

        return $this->json([...$this->presentMail($mail->refresh()), 'send_status' => $mail->send_status, 'send_error' => $mail->send_error]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mail' => $schema->string()->description('ULID of the mail to forward.')->required(),
            'to' => $schema->array()->items($schema->string())->required(),
            'body' => $schema->string()->description('Markdown.'),
        ];
    }
}
