<?php

namespace App\Actions\Docs;

use App\Models\Doc;
use App\Models\DocFolder;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\DB;

class RestoreFolder
{
    /**
     * Bring a trashed folder back with the subfolders and docs trashed with it.
     * If its parent is still in the trash, it lands in the project root.
     */
    public function handle(Actor $actor, DocFolder $folder): DocFolder
    {
        DB::transaction(function () use ($folder) {
            $deletedAt = $folder->deleted_at;
            $folderIds = DocFolder::withTrashed()->whereIn('id', $folder->subtreeIds(withTrashed: true))->where('deleted_at', $deletedAt)->pluck('id')->all();

            if ($folder->parent_id !== null && ! DocFolder::query()->whereKey($folder->parent_id)->exists()) {
                DocFolder::withTrashed()->whereKey($folder->id)->update(['parent_id' => null]);
            }

            DocFolder::withTrashed()->whereIn('id', $folderIds)->update(['deleted_at' => null]);
            Doc::onlyTrashed()->whereIn('folder_id', $folderIds)->where('deleted_at', $deletedAt)->update(['deleted_at' => null]);
        });

        $folder->refresh();
        LiveUpdates::publish($actor->user->id, DocFolder::TYPE, $folder->id, 'restored', [$folder->project_id]);

        return $folder;
    }
}
