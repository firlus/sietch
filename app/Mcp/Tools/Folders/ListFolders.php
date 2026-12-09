<?php

namespace App\Mcp\Tools\Folders;

use App\Mcp\Tools\SietchTool;
use App\Models\Doc;
use App\Models\DocFolder;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('folders_list')]
#[Description('The folder tree of a project (or of the inbox without a project), with the docs in each folder (titles only).')]
#[IsReadOnly]
class ListFolders extends SietchTool
{
    public function handle(Request $request): Response
    {
        $user = $this->user($request);
        $projectId = $request->get('project') ? $this->findProject($user, $request->get('project'))->id : null;

        $folders = DocFolder::query()->ownedBy($user)->where('project_id', $projectId)->orderBy('position')->get();
        $docs = Doc::query()->ownedBy($user)->where('project_id', $projectId)->orderBy('position')->get(['id', 'title', 'folder_id']);

        return $this->json([
            'project_id' => $projectId,
            'folders' => $this->tree($folders, $docs, null),
            'docs' => $this->docsIn($docs, null),
        ]);
    }

    /**
     * @param  Collection<int, DocFolder>  $folders
     * @param  Collection<int, Doc>  $docs
     * @return array<int, array<string, mixed>>
     */
    private function tree(Collection $folders, Collection $docs, ?string $parentId): array
    {
        return $folders->where('parent_id', $parentId)->values()->map(fn (DocFolder $folder) => [
            'id' => $folder->id,
            'name' => $folder->name,
            'folders' => $this->tree($folders, $docs, $folder->id),
            'docs' => $this->docsIn($docs, $folder->id),
        ])->all();
    }

    /**
     * @param  Collection<int, Doc>  $docs
     * @return array<int, array{id: string, title: string}>
     */
    private function docsIn(Collection $docs, ?string $folderId): array
    {
        return $docs->where('folder_id', $folderId)->values()->map(fn (Doc $doc) => ['id' => $doc->id, 'title' => $doc->title])->all();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('Project ID or exact name; omit for the inbox.'),
        ];
    }
}
