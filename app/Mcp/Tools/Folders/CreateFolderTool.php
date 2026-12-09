<?php

namespace App\Mcp\Tools\Folders;

use App\Actions\Docs\CreateFolder;
use App\Http\Resources\DocFolderResource;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('folders_create')]
#[Description('Create a doc folder in the inbox, a project or inside another folder (then it takes that folder\'s project).')]
class CreateFolderTool extends SietchTool
{
    public function handle(Request $request, CreateFolder $createFolder): Response
    {
        $user = $this->user($request);
        $input = $this->resolveProjectArgument($user, $request->all());
        if (! empty($input['parent_id'])) {
            $input['parent_id'] = $this->findFolder($user, $input['parent_id'])->id;
        }

        return $this->json(DocFolderResource::make($createFolder->handle($this->actor($request), $input))->resolve());
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->required(),
            'project_id' => $schema->string()->description('Project ID or exact name; omit for the inbox.'),
            'parent_id' => $schema->string()->description('Parent folder ID or exact name.'),
        ];
    }
}
