<?php

namespace App\Mcp\Tools\Tags;

use App\Mcp\Tools\ProjectPaths;
use App\Mcp\Tools\SietchTool;
use App\Models\Tag;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tags_list')]
#[Description('List labels. Global labels fit every task; project labels only fit tasks inside that project and its subprojects.')]
#[IsReadOnly]
class ListTags extends SietchTool
{
    public function handle(Request $request): Response
    {
        $user = $this->user($request);
        $paths = ProjectPaths::for($user->id);

        return $this->json(['tags' => Tag::query()->ownedBy($user)->withCount('tasks')->orderBy('name')->get()->map(fn (Tag $tag) => [
            'id' => $tag->id,
            'name' => $tag->name,
            'color' => $tag->color,
            'scope' => $tag->project_id ? ($paths[$tag->project_id] ?? $tag->project_id) : 'global',
            'project_id' => $tag->project_id,
            'task_count' => $tag->tasks_count,
        ])->all()]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
