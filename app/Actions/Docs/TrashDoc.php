<?php

namespace App\Actions\Docs;

use App\Models\Doc;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\DB;

class TrashDoc
{
    /**
     * Move the doc to the trash. RestoreDoc undoes this.
     */
    public function handle(Actor $actor, Doc $doc): void
    {
        DB::transaction(function () use ($actor, $doc) {
            $doc->delete();
            $doc->recordActivity($actor, 'deleted');
        });

        LiveUpdates::publish($actor->user->id, Doc::TYPE, $doc->id, 'deleted', [$doc->project_id], $doc->tags()->pluck('tags.id')->all());
    }
}
