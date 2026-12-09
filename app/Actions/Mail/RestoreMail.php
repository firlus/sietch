<?php

namespace App\Actions\Mail;

use App\Jobs\PushMailChangeJob;
use App\Models\Mail;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\DB;

class RestoreMail
{
    /**
     * Bring a trashed mail back, on the server into its inbox (or archive, if it was archived).
     */
    public function handle(Actor $actor, Mail $mail): Mail
    {
        DB::transaction(function () use ($actor, $mail) {
            $mail->restore();
            $mail->recordActivity($actor, 'restored');
        });
        PushMailChangeJob::dispatch([$mail->id], PushMailChangeJob::MOVE, $mail->direction === 'out' ? 'sent' : ($mail->is_archived ? 'archive' : 'inbox'));

        LiveUpdates::publish($actor->user->id, Mail::TYPE, $mail->id, 'restored', [$mail->project_id], $mail->tags()->pluck('tags.id')->all());

        return $mail;
    }
}
