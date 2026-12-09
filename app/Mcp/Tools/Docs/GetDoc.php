<?php

namespace App\Mcp\Tools\Docs;

use App\Http\Resources\ActivityResource;
use App\Http\Resources\CommentResource;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('docs_get')]
#[Description('Get one doc with its markdown body, linked entities, comments and change history.')]
#[IsReadOnly]
class GetDoc extends SietchTool
{
    public function handle(Request $request): Response
    {
        $user = $this->user($request);
        $doc = $this->findDoc($user, $request->get('doc'));
        $doc->load(['comments', 'activities']);

        return $this->json([
            ...$this->presentDoc($doc, withBody: true),
            'links' => $doc->linkedEntities($user),
            'comments' => CommentResource::collection($doc->comments)->resolve(),
            'history' => ActivityResource::collection($doc->activities)->resolve(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'doc' => $schema->string()->description('Doc ULID or exact title.')->required(),
        ];
    }
}
