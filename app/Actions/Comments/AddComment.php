<?php

namespace App\Actions\Comments;

use App\Models\Comment;
use App\Models\Task;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\Validator;

class AddComment
{
    /**
     * Add a markdown comment to a task (later: any commentable entity).
     *
     * @param  array{body?: string}  $input
     */
    public function handle(Actor $actor, Task $task, array $input): Comment
    {
        $data = Validator::make($input, ['body' => ['required', 'string', 'max:20000']])->validate();

        $comment = $task->comments()->create([
            'user_id' => $actor->user->id,
            'body' => $data['body'],
            ...$actor->attributes(),
        ]);
        $task->touch();

        LiveUpdates::publish($actor->user->id, 'task', $task->id, 'commented', [$task->project_id]);

        return $comment;
    }
}
