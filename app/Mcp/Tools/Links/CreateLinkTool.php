<?php

namespace App\Mcp\Tools\Links;

use App\Actions\Links\LinkEntities;
use App\Mcp\Tools\SietchTool;
use App\Support\Entities;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('links_create')]
#[Description('Link two entities by hand (without mentioning one in the other\'s text). Idempotent; direction does not matter.')]
#[IsIdempotent]
class CreateLinkTool extends SietchTool
{
    public function handle(Request $request, LinkEntities $linkEntities): Response
    {
        $user = $this->user($request);
        $from = $this->findEntity($user, $request->get('from'));
        $to = $this->findEntity($user, $request->get('to'));

        $linkEntities->handle($this->actor($request), $from->linkType(), (string) $from->getKey(), $to->linkType(), (string) $to->getKey());

        return $this->json(['linked' => [Entities::present($from), Entities::present($to)]]);
    }

    public function schema(JsonSchema $schema): array
    {
        $format = 'task:ULID, doc:ULID, mail:ULID, project:ULID, or an exact doc title, project name or task title.';

        return [
            'from' => $schema->string()->description($format)->required(),
            'to' => $schema->string()->description($format)->required(),
        ];
    }
}
