<?php

namespace App\Actions\Docs;

use App\Models\Doc;
use App\Models\DocFolder;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\DB;

class TrashFolder
{
    /**
     * Move the folder with all subfolders and docs to the trash, sharing one
     * deletion time so RestoreFolder brings back exactly these.
     */
    public function handle(Actor $actor, DocFolder $folder): void
    {
        DB::transaction(function () use ($folder) {
            $deletedAt = now();
            $folderIds = $folder->subtreeIds();

            Doc::query()->whereIn('folder_id', $folderIds)->update(['deleted_at' => $deletedAt]);
            DocFolder::query()->whereIn('id', $folderIds)->update(['deleted_at' => $deletedAt]);
        });

        LiveUpdates::publish($actor->user->id, DocFolder::TYPE, $folder->id, 'deleted', [$folder->project_id]);
    }
}
