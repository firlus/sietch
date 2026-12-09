<?php

namespace App\Mcp\Tools\Mailboxes;

use App\Actions\Mail\CreateMailbox;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('mailboxes_create')]
#[Description('Connect an IMAP/SMTP mailbox. The connection is tested before saving; wrong credentials return an error and nothing is stored.')]
class CreateMailboxTool extends SietchTool
{
    public function handle(Request $request, CreateMailbox $createMailbox): Response
    {
        $user = $this->user($request);
        $input = Arr::except($request->all(), ['default_project']);
        if ($request->get('default_project') !== null) {
            $input['project_id'] = $this->findProject($user, $request->get('default_project'))->id;
        }

        $mailbox = $createMailbox->handle($this->actor($request), $input);

        return $this->json($this->presentMailbox($mailbox));
    }

    public function schema(JsonSchema $schema): array
    {
        $fields = MailboxSchema::fields($schema);
        foreach (['name', 'email', 'imap_host', 'imap_port', 'imap_encryption', 'imap_username', 'imap_password', 'smtp_host', 'smtp_port', 'smtp_encryption'] as $required) {
            $fields[$required] = $fields[$required]->required();
        }

        return $fields;
    }
}
