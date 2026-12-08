<?php

namespace App\Mcp\Tools\Tags;

use App\Actions\Tags\DeleteTag;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('tags_delete')]
#[Description('Delete a label and remove it from all tasks.')]
#[IsDestructive]
class DeleteTagTool extends SietchTool
{
    public function handle(Request $request, DeleteTag $deleteTag): Response
    {
        $tag = $this->findTag($this->user($request), $request->get('tag'));
        $deleteTag->handle($this->actor($request), $tag);

        return $this->json(['deleted' => $tag->name]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tag' => $schema->string()->description('Tag ID or name.')->required(),
        ];
    }
}
