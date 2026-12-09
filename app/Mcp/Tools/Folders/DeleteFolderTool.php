<?php

namespace App\Mcp\Tools\Folders;

use App\Actions\Docs\TrashFolder;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('folders_delete')]
#[Description('Move a folder with all subfolders and docs to the trash. The user can restore it within 30 days.')]
#[IsDestructive]
class DeleteFolderTool extends SietchTool
{
    public function handle(Request $request, TrashFolder $trashFolder): Response
    {
        $folder = $this->findFolder($this->user($request), $request->get('folder'));
        $trashFolder->handle($this->actor($request), $folder);

        return $this->json(['deleted' => $folder->id, 'name' => $folder->name]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'folder' => $schema->string()->description('Folder ID or exact name.')->required(),
        ];
    }
}
