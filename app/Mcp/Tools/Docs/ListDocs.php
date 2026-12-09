<?php

namespace App\Mcp\Tools\Docs;

use App\Mcp\Tools\SietchTool;
use App\Models\Doc;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('docs_list')]
#[Description('List docs (markdown documents), most recently changed first, without their body. A project filter includes subprojects unless include_subprojects is false.')]
#[IsReadOnly]
class ListDocs extends SietchTool
{
    public function handle(Request $request): Response
    {
        $user = $this->user($request);
        $query = Doc::query()->ownedBy($user)->with(['tags:id,name', 'folder'])->withCount('comments');

        if ($request->get('project')) {
            $query->inProject($this->findProject($user, $request->get('project')), includeDescendants: $request->get('include_subprojects', true) !== false);
        }
        if ($request->get('inbox')) {
            $query->whereNull('project_id');
        }
        if ($request->get('folder')) {
            $query->where('folder_id', $this->findFolder($user, $request->get('folder'))->id);
        }
        if ($search = trim((string) $request->get('search', ''))) {
            $query->where(fn (Builder $inner) => $inner->whereLike('title', "%{$search}%")->orWhereLike('body', "%{$search}%"));
        }
        foreach ((array) $request->get('tags', []) as $tag) {
            $tagId = $this->findTag($user, $tag)->id;
            $query->whereHas('tags', fn (Builder $tags) => $tags->whereKey($tagId));
        }

        $docs = $query->latest('updated_at')->limit(min(max((int) $request->get('limit', 50), 1), 200))->get();

        return $this->json([
            'count' => $docs->count(),
            'docs' => $docs->map(fn (Doc $doc) => $this->presentDoc($doc))->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Project ID or exact name.'),
            'include_subprojects' => $schema->boolean()->description('Default true.'),
            'inbox' => $schema->boolean()->description('Only docs without a project.'),
            'folder' => $schema->string()->description('Folder ID or exact name.'),
            'search' => $schema->string()->description('Text in title or body.'),
            'tags' => $schema->array()->items($schema->string())->description('Label IDs or names; docs must carry all of them.'),
            'limit' => $schema->integer()->description('Default 50, max 200.'),
        ];
    }
}
