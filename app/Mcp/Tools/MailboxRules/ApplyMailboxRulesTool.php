<?php

namespace App\Mcp\Tools\MailboxRules;

use App\Actions\Mail\ApplyMailboxRules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('mailbox_rules_apply')]
#[Description('Re-assign the existing mail of a mailbox by its current rules and default project. Mails placed by hand are never changed. Returns the number of mails that moved.')]
class ApplyMailboxRulesTool extends MailboxRuleTool
{
    public function handle(Request $request, ApplyMailboxRules $applyRules): Response
    {
        $mailbox = $this->findMailbox($this->user($request), $request->get('mailbox'));
        $changed = $applyRules->handle($this->actor($request), $mailbox);

        return $this->json(['mailbox' => $mailbox->name, 'reassigned' => $changed]);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['mailbox' => $schema->string()->description('Mailbox ID, display name or address.')->required()];
    }
}
