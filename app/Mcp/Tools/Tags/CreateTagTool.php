<?php

namespace App\Mcp\Tools\Tags;

use App\Actions\Tags\CreateTag;
use App\Enums\LabelColor;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('tags_create')]
#[Description('Create a label: global, or scoped to a project (then usable inside that project\'s subtree).')]
class CreateTagTool extends SietchTool
{
    public function handle(Request $request, CreateTag $createTag): Response
    {
        $user = $this->user($request);
        $tag = $createTag->handle($this->actor($request), $this->resolveProjectArgument($user, $request->all()));

        return $this->json(['id' => $tag->id, 'name' => $tag->name, 'color' => $tag->color, 'project_id' => $tag->project_id]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->required(),
            'color' => $schema->string()->enum(LabelColor::values()),
            'project_id' => $schema->string()->description('Project ID or name; omit for a global label.'),
        ];
    }
}
