<?php

namespace App\Actions\Docs;

use App\Actions\Projects\ProjectRules;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Validation rules shared by the doc and folder actions (web and MCP).
 */
final class DocRules
{
    /**
     * @return array<string, mixed>
     */
    public static function createDoc(User $user): array
    {
        return [
            'title' => ['required', 'string', 'max:500'],
            ...self::docFields($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function updateDoc(User $user): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:500'],
            ...self::docFields($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function createFolder(User $user): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            ...self::folderFields($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function updateFolder(User $user): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            ...self::folderFields($user),
        ];
    }

    public static function ownedFolder(User $user): Exists
    {
        return Rule::exists('doc_folders', 'id')->where('user_id', $user->id)->whereNull('deleted_at');
    }

    /**
     * @return array<string, mixed>
     */
    private static function docFields(User $user): array
    {
        return [
            'body' => ['sometimes', 'nullable', 'string', 'max:2000000'],
            'project_id' => ['sometimes', 'nullable', 'string', ProjectRules::ownedProject($user)],
            'folder_id' => ['sometimes', 'nullable', 'string', self::ownedFolder($user)],
            'position' => ['sometimes', 'numeric'],
            'tag_ids' => ['sometimes', 'array'],
            'tag_ids.*' => ['string', Rule::exists('tags', 'id')->where('user_id', $user->id)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function folderFields(User $user): array
    {
        return [
            'project_id' => ['sometimes', 'nullable', 'string', ProjectRules::ownedProject($user)],
            'parent_id' => ['sometimes', 'nullable', 'string', self::ownedFolder($user)],
            'position' => ['sometimes', 'numeric'],
        ];
    }
}
