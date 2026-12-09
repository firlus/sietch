<?php

namespace App\Mcp\Tools\MailboxRules;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('mailbox_rules_list')]
#[Description('List the project rules of a mailbox in priority order. The first rule whose pattern matches the sender (field "from") or a recipient (field "to": To, Cc, Delivered-To) decides the project of an arriving mail; otherwise the mailbox default project (fallback_project_id) or the inbox.')]
#[IsReadOnly]
class ListMailboxRules extends MailboxRuleTool
{
    public function handle(Request $request): Response
    {
        return $this->json($this->presentRules($this->findMailbox($this->user($request), $request->get('mailbox'))));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['mailbox' => $schema->string()->description('Mailbox ID, display name or address.')->required()];
    }
}
