<?php

namespace App\Mcp\Tools\Docs;

use App\Actions\Docs\UpdateDoc;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('docs_update')]
#[Description('Change a doc. body replaces the whole content; append adds text at the end (after a blank line) without resending the rest.')]
#[IsIdempotent]
class UpdateDocTool extends SietchTool
{
    use DocFieldsSchema;

    public function handle(Request $request, UpdateDoc $updateDoc): Response
    {
        $user = $this->user($request);
        $doc = $this->findDoc($user, $request->get('doc'));
        $input = $this->resolveDocArguments($user, collect($request->all())->except(['doc', 'append'])->all());

        $append = (string) $request->get('append', '');
        if ($append !== '') {
            $base = rtrim((string) ($input['body'] ?? $doc->body));
            $input['body'] = $base === '' ? $append : $base."\n\n".$append;
        }

        $doc = $updateDoc->handle($this->actor($request), $doc, $input);

        return $this->json($this->presentDoc($doc->refresh(), withBody: true));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'doc' => $schema->string()->description('Doc ULID or exact title.')->required(),
            'title' => $schema->string(),
            ...$this->docFields($schema),
            'append' => $schema->string()->description('Markdown to append to the body.'),
        ];
    }
}
