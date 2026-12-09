<?php

namespace App\Actions\Mail;

use App\Jobs\SyncMailboxJob;
use App\Models\Mailbox;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\Validator;

class CreateMailbox
{
    public function __construct(private readonly CheckMailboxConnection $checkConnection) {}

    /**
     * Validate, test the connection and store a new mailbox.
     *
     * @param  array<string, mixed>  $input
     */
    public function handle(Actor $actor, array $input): Mailbox
    {
        $data = Validator::make($input, MailboxRules::create($actor->user))->validate();

        $mailbox = new Mailbox($data);
        $mailbox->user()->associate($actor->user);
        $mailbox->position = (float) Mailbox::query()->ownedBy($actor->user)->max('position') + 1;

        $this->checkConnection->handle($mailbox);
        $mailbox->save();

        LiveUpdates::publish($actor->user->id, 'mailbox', $mailbox->id, 'created');
        SyncMailboxJob::dispatch($mailbox->id);

        return $mailbox;
    }
}
