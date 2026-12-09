<?php

namespace App\Actions\Docs;

use App\Models\Doc;
use App\Models\DocFolder;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\DB;

class RestoreDoc
{
    /**
     * Bring a trashed doc back. If its folder is still in the trash, the doc
     * lands in the root of its project.
     */
    public function handle(Actor $actor, Doc $doc): Doc
    {
        DB::transaction(function () use ($actor, $doc) {
            if ($doc->folder_id !== null && ! DocFolder::query()->whereKey($doc->folder_id)->exists()) {
                $doc->folder_id = null;
            }
            $doc->restore();
            $doc->recordActivity($actor, 'restored');
        });

        LiveUpdates::publish($actor->user->id, Doc::TYPE, $doc->id, 'restored', [$doc->project_id], $doc->tags()->pluck('tags.id')->all());

        return $doc;
    }
}
