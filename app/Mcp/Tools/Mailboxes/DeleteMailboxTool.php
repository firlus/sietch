<?php

namespace App\Mcp\Tools\Mailboxes;

use App\Actions\Mail\DeleteMailbox;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('mailboxes_delete')]
#[Description('Disconnect a mailbox. Sietch forgets it and all mail synced from it; the server keeps its mail.')]
#[IsDestructive]
class DeleteMailboxTool extends SietchTool
{
    public function handle(Request $request, DeleteMailbox $deleteMailbox): Response
    {
        $mailbox = $this->findMailbox($this->user($request), $request->get('mailbox'));
        $deleteMailbox->handle($this->actor($request), $mailbox);

        return $this->json(['deleted' => $mailbox->name]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mailbox' => $schema->string()->description('Mailbox ID, display name or address.')->required(),
        ];
    }
}
