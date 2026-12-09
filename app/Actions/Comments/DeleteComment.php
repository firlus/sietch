<?php

namespace App\Actions\Comments;

use App\Actions\Links\SyncMentions;
use App\Models\Comment;
use App\Models\Contracts\Linkable;
use App\Support\Actor;
use App\Support\LiveUpdates;

class DeleteComment
{
    public function __construct(private SyncMentions $syncMentions) {}

    public function handle(Actor $actor, Comment $comment): void
    {
        $commentable = $comment->loadMissing('commentable')->commentable;
        $comment->delete();

        if ($commentable instanceof Linkable) {
            $this->syncMentions->forget($commentable, 'comment:'.$comment->id);
            LiveUpdates::publish($actor->user->id, $commentable->linkType(), (string) $commentable->getKey(), 'commented', [$commentable->getAttribute('project_id')]);
        }
    }
}
