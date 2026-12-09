<?php

namespace App\Actions\Mail;

use App\Models\MailboxRule;
use App\Support\Actor;
use App\Support\LiveUpdates;

class DeleteMailboxRule
{
    /**
     * Remove a rule. Mails it assigned keep their project until the rules are applied again.
     */
    public function handle(Actor $actor, MailboxRule $rule): void
    {
        $rule->delete();
        LiveUpdates::publish($actor->user->id, 'mailbox', $rule->mailbox_id, 'updated');
    }
}
