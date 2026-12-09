<?php

namespace App\Actions\Trash;

use App\Models\Activity;
use App\Models\Comment;
use App\Support\LiveUpdates;
use App\Support\Trash;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class PurgeEntity
{
    /**
     * Delete a trashed root and everything trashed with it for good: records,
     * comments, history and links. Cannot be undone.
     */
    public function handle(Model $root): void
    {
        $members = Trash::members($root);

        DB::transaction(function () use ($members) {
            foreach ($members as $member) {
                Comment::query()->where('commentable_type', $member->getMorphClass())->where('commentable_id', $member->getKey())->delete();
                Activity::query()->where('subject_type', $member->getMorphClass())->where('subject_id', $member->getKey())->delete();
                $member->forceDelete();
            }
        });

        LiveUpdates::publish((int) $root->getAttribute('user_id'), $root->getMorphClass(), (string) $root->getKey(), 'purged');
    }
}
