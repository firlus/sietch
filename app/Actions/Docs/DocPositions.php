<?php

namespace App\Actions\Docs;

use App\Models\Doc;
use App\Models\DocFolder;

/**
 * Next free positions in a folder or a project's root.
 */
final class DocPositions
{
    public static function next(int $userId, ?string $projectId, ?string $folderId): float
    {
        return (float) Doc::query()
            ->where('user_id', $userId)
            ->when($folderId, fn ($query) => $query->where('folder_id', $folderId), fn ($query) => $query->whereNull('folder_id')->where('project_id', $projectId))
            ->max('position') + 1;
    }

    public static function nextFolder(int $userId, ?string $projectId, ?string $parentId): float
    {
        return (float) DocFolder::query()
            ->where('user_id', $userId)
            ->when($parentId, fn ($query) => $query->where('parent_id', $parentId), fn ($query) => $query->whereNull('parent_id')->where('project_id', $projectId))
            ->max('position') + 1;
    }
}
