<?php

namespace App\Actions\Mail;

use App\Mail\Client\MailClientFactory;
use App\Mail\Client\MailConnectionException;
use App\Mail\Client\SmtpSender;
use App\Models\Mailbox;
use Illuminate\Validation\ValidationException;

/**
 * Logs in to IMAP and SMTP with the (unsaved) mailbox settings; failures become field errors.
 */
class CheckMailboxConnection
{
    public function __construct(
        private readonly MailClientFactory $clients,
        private readonly SmtpSender $smtp,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(Mailbox $mailbox): void
    {
        $client = $this->clients->make($mailbox->imapSettings());
        try {
            $client->testConnection();
        } catch (MailConnectionException $exception) {
            throw ValidationException::withMessages(['imap_host' => 'IMAP: '.$exception->getMessage()]);
        } finally {
            $client->disconnect();
        }

        try {
            $this->smtp->testConnection($mailbox->smtpSettings());
        } catch (MailConnectionException $exception) {
            throw ValidationException::withMessages(['smtp_host' => 'SMTP: '.$exception->getMessage()]);
        }
    }
}
