<?php

namespace App\Mcp\Tools\Folders;

use App\Actions\Docs\UpdateFolder;
use App\Http\Resources\DocFolderResource;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('folders_update')]
#[Description('Rename or move a folder. Moving to another project takes all subfolders and docs along.')]
#[IsIdempotent]
class UpdateFolderTool extends SietchTool
{
    public function handle(Request $request, UpdateFolder $updateFolder): Response
    {
        $user = $this->user($request);
        $folder = $this->findFolder($user, $request->get('folder'));
        $input = $this->resolveProjectArgument($user, collect($request->all())->except('folder')->all());
        if (! empty($input['parent_id'])) {
            $input['parent_id'] = $this->findFolder($user, $input['parent_id'])->id;
        }

        return $this->json(DocFolderResource::make($updateFolder->handle($this->actor($request), $folder, $input))->resolve());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'folder' => $schema->string()->description('Folder ID or exact name.')->required(),
            'name' => $schema->string(),
            'project_id' => $schema->string()->description('Project ID or exact name; null for the inbox.'),
            'parent_id' => $schema->string()->description('Parent folder ID or exact name; null for the project root.'),
        ];
    }
}
