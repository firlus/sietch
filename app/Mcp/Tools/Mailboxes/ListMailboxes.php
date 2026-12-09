<?php

namespace App\Mcp\Tools\Mailboxes;

use App\Mcp\Tools\SietchTool;
use App\Models\Mailbox;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('mailboxes_list')]
#[Description('List the connected IMAP/SMTP mailboxes with display name, address, default project and sync state. Passwords are never returned.')]
#[IsReadOnly]
class ListMailboxes extends SietchTool
{
    public function handle(Request $request): Response
    {
        $mailboxes = Mailbox::query()->ownedBy($this->user($request))->orderBy('position')->get();

        return $this->json(['mailboxes' => $mailboxes->map(fn (Mailbox $mailbox) => $this->presentMailbox($mailbox))->all()]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
