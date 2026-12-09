<?php

namespace App\Mcp\Tools\Docs;

use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * Shared doc arguments for docs_create and docs_update.
 */
trait DocFieldsSchema
{
    /**
     * @return array<string, mixed>
     */
    protected function docFields(JsonSchema $schema): array
    {
        return [
            'body' => $schema->string()->description('Markdown. Mention entities with [[task:ULID]], [[doc:ULID]], [[project:ULID]] or the shorthands [[task:Exact title]], [[doc:Exact title]], [[project:Name]]; mentions become links.'),
            'project_id' => $schema->string()->description('Project ID or exact name; null for the inbox. Ignored when folder_id is set (a doc takes its folder\'s project).'),
            'folder_id' => $schema->string()->description('Folder ID or exact name; null for the project root.'),
            'tag_ids' => $schema->array()->items($schema->string())->description('Label IDs or names; replaces all labels.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function resolveDocArguments(User $user, array $input): array
    {
        $input = $this->resolveTagArgument($user, $this->resolveProjectArgument($user, $input));
        if (isset($input['folder_id']) && is_string($input['folder_id']) && $input['folder_id'] !== '') {
            $input['folder_id'] = $this->findFolder($user, $input['folder_id'])->id;
        }

        return $input;
    }
}
