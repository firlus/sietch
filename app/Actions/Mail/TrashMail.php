<?php

namespace App\Actions\Mail;

use App\Jobs\PushMailChangeJob;
use App\Models\Mail;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\DB;

class TrashMail
{
    /**
     * Move the mail to the trash, in Sietch and on the server. RestoreMail undoes this.
     */
    public function handle(Actor $actor, Mail $mail): void
    {
        DB::transaction(function () use ($actor, $mail) {
            $mail->delete();
            $mail->recordActivity($actor, 'deleted');
        });
        PushMailChangeJob::dispatch([$mail->id], PushMailChangeJob::MOVE, 'trash');

        LiveUpdates::publish($actor->user->id, Mail::TYPE, $mail->id, 'deleted', [$mail->project_id], $mail->tags()->pluck('tags.id')->all());
    }
}
