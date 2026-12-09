<?php

namespace App\Mcp\Tools\Docs;

use App\Actions\Docs\TrashDoc;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('docs_delete')]
#[Description('Move a doc to the trash. docs_restore brings it back within 30 days.')]
#[IsDestructive]
class DeleteDocTool extends SietchTool
{
    public function handle(Request $request, TrashDoc $trashDoc): Response
    {
        $doc = $this->findDoc($this->user($request), $request->get('doc'));
        $trashDoc->handle($this->actor($request), $doc);

        return $this->json(['deleted' => $doc->id, 'title' => $doc->title]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'doc' => $schema->string()->description('Doc ULID or exact title.')->required(),
        ];
    }
}
