<?php

namespace App\Mcp\Tools\MailboxRules;

use App\Actions\Mail\MoveMailboxRule;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('mailbox_rules_move')]
#[Description('Change the priority of a rule by placing it directly before or after another rule of the same mailbox.')]
class MoveMailboxRuleTool extends MailboxRuleTool
{
    public function handle(Request $request, MoveMailboxRule $moveRule): Response
    {
        $rule = $this->findRule($this->user($request), $request->get('rule'));
        $moveRule->handle($this->actor($request), $rule, $request->get('before'), $request->get('after'));

        return $this->json($this->presentRules($rule->mailbox));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'rule' => $schema->string()->required(),
            'before' => $schema->string()->description('Rule ID to move before.'),
            'after' => $schema->string()->description('Rule ID to move after.'),
        ];
    }
}
