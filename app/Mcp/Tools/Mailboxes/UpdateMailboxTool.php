<?php

namespace App\Mcp\Tools\Mailboxes;

use App\Actions\Mail\UpdateMailbox;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('mailboxes_update')]
#[Description('Change a mailbox: display name, sender, servers, credentials or default project (null = inbox). Changed connection settings are tested before saving.')]
#[IsIdempotent]
class UpdateMailboxTool extends SietchTool
{
    public function handle(Request $request, UpdateMailbox $updateMailbox): Response
    {
        $user = $this->user($request);
        $mailbox = $this->findMailbox($user, $request->get('mailbox'));
        $input = Arr::except($request->all(), ['mailbox', 'default_project']);
        if (array_key_exists('default_project', $request->all())) {
            $input['project_id'] = $request->get('default_project') === null ? null : $this->findProject($user, $request->get('default_project'))->id;
        }

        $mailbox = $updateMailbox->handle($this->actor($request), $mailbox, $input);

        return $this->json($this->presentMailbox($mailbox));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mailbox' => $schema->string()->description('Mailbox ID, display name or address.')->required(),
            ...MailboxSchema::fields($schema),
        ];
    }
}
