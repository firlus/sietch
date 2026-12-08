<?php

namespace App\Mcp\Tools\Tags;

use App\Actions\Tags\UpdateTag;
use App\Enums\LabelColor;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('tags_update')]
#[Description('Rename a label or change its color.')]
class UpdateTagTool extends SietchTool
{
    public function handle(Request $request, UpdateTag $updateTag): Response
    {
        $user = $this->user($request);
        $tag = $updateTag->handle($this->actor($request), $this->findTag($user, $request->get('tag')), Arr::only($request->all(), ['name', 'color']));

        return $this->json(['id' => $tag->id, 'name' => $tag->name, 'color' => $tag->color, 'project_id' => $tag->project_id]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tag' => $schema->string()->description('Tag ID or name.')->required(),
            'name' => $schema->string(),
            'color' => $schema->string()->enum(LabelColor::values()),
        ];
    }
}
