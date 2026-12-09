<?php

namespace App\Mcp\Tools\Mails;

use App\Actions\Mail\SendMail;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('mails_send')]
#[Description('Send a new mail right away from one of the mailboxes. body is Markdown (sent as text and rendered HTML). Returns the sent mail; send_status "failed" includes the SMTP error. Only send what the user asked for.')]
class SendMailTool extends SietchTool
{
    public function handle(Request $request, SendMail $sendMail): Response
    {
        $user = $this->user($request);
        $mailbox = $this->findMailbox($user, $request->get('mailbox'));
        $input = ['mailbox_id' => $mailbox->id, ...array_intersect_key($request->all(), array_flip(['to', 'cc', 'bcc', 'subject', 'body']))];
        if ($request->get('project') !== null) {
            $input['project_id'] = $this->findProject($user, $request->get('project'))->id;
        }
        $mail = $sendMail->handle($this->actor($request), $input, delay: false);

        return $this->json([...$this->presentMail($mail->refresh()), 'send_status' => $mail->send_status, 'send_error' => $mail->send_error]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mailbox' => $schema->string()->description('Mailbox ID, display name or address to send from.')->required(),
            'to' => $schema->array()->items($schema->string())->description('Recipient addresses.')->required(),
            'cc' => $schema->array()->items($schema->string()),
            'bcc' => $schema->array()->items($schema->string()),
            'subject' => $schema->string()->required(),
            'body' => $schema->string()->description('Markdown.')->required(),
            'project' => $schema->string()->description('Project ID or exact name to file the mail in.'),
        ];
    }
}
