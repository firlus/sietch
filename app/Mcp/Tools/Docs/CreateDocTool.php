<?php

namespace App\Mcp\Tools\Docs;

use App\Actions\Docs\CreateDoc;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('docs_create')]
#[Description('Create a doc (markdown document) in the inbox, a project or a folder.')]
class CreateDocTool extends SietchTool
{
    use DocFieldsSchema;

    public function handle(Request $request, CreateDoc $createDoc): Response
    {
        $user = $this->user($request);
        $doc = $createDoc->handle($this->actor($request), $this->resolveDocArguments($user, $request->all()));

        return $this->json($this->presentDoc($doc, withBody: true));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->description('Plain text, no mentions.')->required(),
            ...$this->docFields($schema),
        ];
    }
}
