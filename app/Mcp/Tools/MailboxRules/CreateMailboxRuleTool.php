<?php

namespace App\Mcp\Tools\MailboxRules;

use App\Actions\Mail\CreateMailboxRule;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('mailbox_rules_create')]
#[Description('Add a project rule to a mailbox: mail from (field "from") or to (field "to") an address or *@domain goes into the project. New rules come last unless before/after names another rule. Existing mail is not changed; call mailbox_rules_apply for that.')]
class CreateMailboxRuleTool extends MailboxRuleTool
{
    public function handle(Request $request, CreateMailboxRule $createRule): Response
    {
        $user = $this->user($request);
        $mailbox = $this->findMailbox($user, $request->get('mailbox'));
        $createRule->handle($this->actor($request), $mailbox, [
            'field' => $request->get('field'),
            'pattern' => $request->get('pattern'),
            'project_id' => $this->findProject($user, $request->get('project'))->id,
            'before' => $request->get('before'),
            'after' => $request->get('after'),
        ]);

        return $this->json($this->presentRules($mailbox));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mailbox' => $schema->string()->description('Mailbox ID, display name or address.')->required(),
            'field' => $schema->string()->enum(['from', 'to'])->required(),
            'pattern' => $schema->string()->description('An address (name@firma.de) or a domain wildcard (*@firma.de).')->required(),
            'project' => $schema->string()->description('Project ID or exact name.')->required(),
            'before' => $schema->string()->description('Rule ID to insert before (higher priority).'),
            'after' => $schema->string()->description('Rule ID to insert after.'),
        ];
    }
}
