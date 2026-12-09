<?php

namespace App\Actions\Mail;

use App\Models\Mailbox;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\Validator;

class UpdateMailbox
{
    private const CONNECTION_FIELDS = ['imap_host', 'imap_port', 'imap_encryption', 'imap_username', 'imap_password', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'smtp_password'];

    public function __construct(private readonly CheckMailboxConnection $checkConnection) {}

    /**
     * Change name, addresses, servers or default project. Empty passwords keep the stored ones;
     * changed connection settings are tested before saving.
     *
     * @param  array<string, mixed>  $input
     */
    public function handle(Actor $actor, Mailbox $mailbox, array $input): Mailbox
    {
        $data = Validator::make($input, MailboxRules::update($actor->user))->validate();
        foreach (['imap_password', 'smtp_password'] as $password) {
            if (array_key_exists($password, $data) && ($data[$password] === null || $data[$password] === '')) {
                unset($data[$password]);
            }
        }

        $mailbox->fill($data);
        if ($mailbox->isDirty(self::CONNECTION_FIELDS)) {
            $this->checkConnection->handle($mailbox);
            $mailbox->last_error = null;
        }
        $mailbox->save();

        LiveUpdates::publish($actor->user->id, 'mailbox', $mailbox->id, 'updated');

        return $mailbox;
    }
}
