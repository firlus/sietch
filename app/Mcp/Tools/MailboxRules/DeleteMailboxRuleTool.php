<?php

namespace App\Mcp\Tools\MailboxRules;

use App\Actions\Mail\DeleteMailboxRule;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('mailbox_rules_delete')]
#[Description('Remove a mailbox rule. Mails it assigned keep their project until mailbox_rules_apply runs.')]
#[IsDestructive]
class DeleteMailboxRuleTool extends MailboxRuleTool
{
    public function handle(Request $request, DeleteMailboxRule $deleteRule): Response
    {
        $rule = $this->findRule($this->user($request), $request->get('rule'));
        $mailbox = $rule->mailbox;
        $deleteRule->handle($this->actor($request), $rule);

        return $this->json($this->presentRules($mailbox));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['rule' => $schema->string()->description('Rule ID.')->required()];
    }
}
