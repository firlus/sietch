<?php

namespace App\Actions\Mail;

use App\Models\Mailbox;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\Storage;

class DeleteMailbox
{
    /**
     * Remove the mailbox and everything synced from it. The server keeps its mail.
     */
    public function handle(Actor $actor, Mailbox $mailbox): void
    {
        $id = $mailbox->id;
        $mailbox->delete();
        Storage::disk('local')->deleteDirectory("mail/{$id}");

        LiveUpdates::publish($actor->user->id, 'mailbox', $id, 'deleted');
    }
}
