<?php

namespace App\Mcp\Tools\Mails;

use App\Actions\Mail\TrashMail;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('mails_delete')]
#[Description('Move a mail to the trash (Sietch keeps it 30 days; on the server it moves to the trash folder). mails_restore undoes this. Prefer archiving via mails_update.')]
#[IsDestructive]
class DeleteMailTool extends SietchTool
{
    public function handle(Request $request, TrashMail $trashMail): Response
    {
        $mail = $this->findMail($this->user($request), $request->get('mail'));
        $trashMail->handle($this->actor($request), $mail);

        return $this->json(['trashed' => $mail->linkTitle(), 'id' => $mail->id]);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['mail' => $schema->string()->description('Mail ULID.')->required()];
    }
}
