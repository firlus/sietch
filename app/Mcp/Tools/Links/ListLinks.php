<?php

namespace App\Mcp\Tools\Links;

use App\Mcp\Tools\SietchTool;
use App\Support\Entities;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('links_list')]
#[Description('All entities linked with one entity, in both directions. kinds: "mention" (from a [[…]] mention in text) "related" (linked by hand) and/or "created_from" (task created from a mail).')]
#[IsReadOnly]
class ListLinks extends SietchTool
{
    public function handle(Request $request): Response
    {
        $user = $this->user($request);
        $entity = $this->findEntity($user, $request->get('entity'));

        return $this->json([
            'entity' => Entities::present($entity),
            'links' => $entity->linkedEntities($user),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'entity' => $schema->string()->description('task:ULID, doc:ULID, mail:ULID, project:ULID, or an exact doc title, project name or task title.')->required(),
        ];
    }
}
