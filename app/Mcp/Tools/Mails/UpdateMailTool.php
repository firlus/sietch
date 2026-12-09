<?php

namespace App\Mcp\Tools\Mails;

use App\Actions\Mail\UpdateMail;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('mails_update')]
#[Description('Move a mail into a project (project null = inbox; counts as a manual assignment that rules never change), set its labels, mark it read/unread or archive/unarchive it. Read and archive state are synced to the mail server.')]
#[IsIdempotent]
class UpdateMailTool extends SietchTool
{
    public function handle(Request $request, UpdateMail $updateMail): Response
    {
        $user = $this->user($request);
        $mail = $this->findMail($user, $request->get('mail'));
        $input = $this->resolveTagArgument($user, $this->resolveProjectArgument($user, array_intersect_key($request->all(), array_flip(['project_id', 'tags', 'tag_ids', 'is_read', 'is_archived']))));

        $updateMail->handle($this->actor($request), $mail, $input);

        return $this->json($this->presentMail($mail->refresh()));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mail' => $schema->string()->description('Mail ULID.')->required(),
            'project_id' => $schema->string()->description('Project ID or exact name; null moves the mail to the inbox.')->nullable(),
            'tag_ids' => $schema->array()->items($schema->string())->description('Label IDs or exact names; replaces the current labels.'),
            'is_read' => $schema->boolean(),
            'is_archived' => $schema->boolean(),
        ];
    }
}
