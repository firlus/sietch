<?php

namespace App\Mcp\Tools\Docs;

use App\Actions\Docs\RestoreDoc;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('docs_restore')]
#[Description('Restore a doc from the trash.')]
class RestoreDocTool extends SietchTool
{
    public function handle(Request $request, RestoreDoc $restoreDoc): Response
    {
        $doc = $this->findDoc($this->user($request), $request->get('doc'), withTrashed: true);
        $doc = $restoreDoc->handle($this->actor($request), $doc);

        return $this->json($this->presentDoc($doc));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'doc' => $schema->string()->description('Doc ULID or exact title.')->required(),
        ];
    }
}
