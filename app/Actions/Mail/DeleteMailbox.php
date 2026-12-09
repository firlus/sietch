<?php

namespace App\Actions\Mail;

use App\Models\Mailbox;
use App\Support\Actor;
use App\Support\LiveUpdates;

class DeleteMailbox
{
    /**
     * Remove the mailbox and everything synced from it. The server keeps its mail.
     */
    public function handle(Actor $actor, Mailbox $mailbox): void
    {
        $id = $mailbox->id;
        $mailbox->delete();

        LiveUpdates::publish($actor->user->id, 'mailbox', $id, 'deleted');
    }
}
