<?php

namespace App\Mcp\Tools\Mails;

use App\Actions\Mail\RestoreMail;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('mails_restore')]
#[Description('Restore a mail from the trash.')]
class RestoreMailTool extends SietchTool
{
    public function handle(Request $request, RestoreMail $restoreMail): Response
    {
        $mail = $this->findMail($this->user($request), $request->get('mail'), withTrashed: true);
        abort_unless($mail->trashed(), 422, 'Die Mail ist nicht im Papierkorb.');
        $restoreMail->handle($this->actor($request), $mail);

        return $this->json($this->presentMail($mail));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['mail' => $schema->string()->description('Mail ULID.')->required()];
    }
}
