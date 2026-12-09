<?php

namespace Tests\Fakes;

use App\Mail\Client\MailConnectionException;
use App\Mail\Client\MailServerSettings;
use App\Mail\Client\SmtpSender;
use Symfony\Component\Mime\Email;

/**
 * Collects sent mail instead of talking to an SMTP server.
 */
class FakeSmtpSender extends SmtpSender
{
    /** @var array<int, array{smtp: MailServerSettings, message: Email}> */
    public array $sent = [];

    public bool $failing = false;

    public function send(MailServerSettings $smtp, Email $message): string
    {
        if ($this->failing) {
            throw new MailConnectionException("{$smtp->host} ist nicht erreichbar. Server und Port prüfen.");
        }
        $id = $message->getHeaders()->get('Message-ID')?->getBodyAsString() ?? bin2hex(random_bytes(8)).'@sietch.test';
        $this->sent[] = ['smtp' => $smtp, 'message' => $message];

        return trim($id, '<>');
    }

    public function testConnection(MailServerSettings $smtp): void
    {
        if ($this->failing) {
            throw new MailConnectionException("{$smtp->host} ist nicht erreichbar. Server und Port prüfen.");
        }
    }
}
