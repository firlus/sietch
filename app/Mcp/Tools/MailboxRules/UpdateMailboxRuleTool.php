<?php

namespace App\Mcp\Tools\MailboxRules;

use App\Actions\Mail\UpdateMailboxRule;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('mailbox_rules_update')]
#[Description('Change the field, pattern or project of a mailbox rule.')]
#[IsIdempotent]
class UpdateMailboxRuleTool extends MailboxRuleTool
{
    public function handle(Request $request, UpdateMailboxRule $updateRule): Response
    {
        $user = $this->user($request);
        $rule = $this->findRule($user, $request->get('rule'));
        $input = array_intersect_key($request->all(), array_flip(['field', 'pattern']));
        if ($request->get('project') !== null) {
            $input['project_id'] = $this->findProject($user, $request->get('project'))->id;
        }
        $updateRule->handle($this->actor($request), $rule, $input);

        return $this->json($this->presentRules($rule->mailbox));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'rule' => $schema->string()->description('Rule ID from mailbox_rules_list.')->required(),
            'field' => $schema->string()->enum(['from', 'to']),
            'pattern' => $schema->string(),
            'project' => $schema->string()->description('Project ID or exact name.'),
        ];
    }
}
