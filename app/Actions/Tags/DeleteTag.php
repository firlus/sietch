<?php

namespace App\Actions\Tags;

use App\Models\Tag;
use App\Support\Actor;
use App\Support\LiveUpdates;

class DeleteTag
{
    /**
     * Delete the tag and remove it from every entity carrying it.
     */
    public function handle(Actor $actor, Tag $tag): void
    {
        $tagId = $tag->id;
        $projectId = $tag->project_id;

        $tag->delete();

        LiveUpdates::publish($actor->user->id, 'tag', $tagId, 'deleted', [$projectId], [$tagId]);
    }
}
