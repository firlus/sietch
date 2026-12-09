<?php

namespace App\Actions\Comments;

use App\Actions\Links\SyncMentions;
use App\Models\Comment;
use App\Models\Contracts\Linkable;
use App\Support\Actor;
use App\Support\LiveUpdates;
use App\Support\Mentions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AddComment
{
    public function __construct(private SyncMentions $syncMentions) {}

    /**
     * Add a markdown comment to a commentable entity (task, doc). Mentions in
     * the comment link the commented entity with their targets.
     *
     * @param  Model&Linkable  $commentable  a model using HasComments
     * @param  array{body?: string}  $input
     */
    public function handle(Actor $actor, Model&Linkable $commentable, array $input): Comment
    {
        $data = Validator::make($input, ['body' => ['required', 'string', 'max:20000']])->validate();

        $comment = DB::transaction(function () use ($actor, $commentable, $data) {
            $comment = $commentable->comments()->create([
                'user_id' => $actor->user->id,
                'body' => Mentions::normalize($actor->user, $data['body']),
                ...$actor->attributes(),
            ]);
            $commentable->touch();
            $this->syncMentions->handle($actor, $commentable, 'comment:'.$comment->id, $comment->body);

            return $comment;
        });

        LiveUpdates::publish($actor->user->id, $commentable->linkType(), (string) $commentable->getKey(), 'commented', [$commentable->getAttribute('project_id')]);

        return $comment;
    }
}
