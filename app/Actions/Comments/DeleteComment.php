<?php

namespace App\Actions\Comments;

use App\Models\Comment;
use App\Models\Task;
use App\Support\Actor;
use App\Support\LiveUpdates;

class DeleteComment
{
    public function handle(Actor $actor, Comment $comment): void
    {
        $task = $comment->loadMissing('commentable')->commentable;
        $comment->delete();

        if ($task instanceof Task) {
            LiveUpdates::publish($actor->user->id, 'task', $task->id, 'commented', [$task->project_id]);
        }
    }
}
