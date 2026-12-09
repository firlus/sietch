<?php

namespace App\Mcp\Tools\Mailboxes;

use App\Actions\Mail\SyncMailbox;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('mailboxes_sync')]
#[Description('Fetch new mail from a mailbox now instead of waiting for the next automatic sync (every minute). Returns the number of new mails and the last error, if any.')]
class SyncMailboxTool extends SietchTool
{
    public function handle(Request $request, SyncMailbox $syncMailbox): Response
    {
        $mailbox = $this->findMailbox($this->user($request), $request->get('mailbox'));
        $created = $syncMailbox->handle($mailbox);
        $mailbox->refresh();

        return $this->json(['mailbox' => $mailbox->name, 'new_mails' => $created, 'last_error' => $mailbox->last_error]);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['mailbox' => $schema->string()->description('Mailbox ID, display name or address.')->required()];
    }
}
