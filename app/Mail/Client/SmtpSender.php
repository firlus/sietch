<?php

namespace App\Mail\Client;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Sends mail over a mailbox's SMTP server (Symfony Mailer).
 */
class SmtpSender
{
    /**
     * Send the message and return its Message-ID (without angle brackets).
     *
     * @throws MailConnectionException
     */
    public function send(MailServerSettings $smtp, Email $message): string
    {
        $transport = $this->transport($smtp);

        try {
            $sent = $transport->send($message);
        } catch (Throwable $exception) {
            throw MailConnectionException::from($exception, $smtp->host);
        }

        return trim((string) $sent?->getMessageId(), '<>');
    }

    /**
     * @throws MailConnectionException
     */
    public function testConnection(MailServerSettings $smtp): void
    {
        try {
            $this->transport($smtp)->start();
        } catch (Throwable $exception) {
            throw MailConnectionException::from($exception, $smtp->host);
        }
    }

    private function transport(MailServerSettings $smtp): EsmtpTransport
    {
        $transport = new EsmtpTransport($smtp->host, $smtp->port, $smtp->encryption === 'ssl' ? true : null);
        if ($smtp->encryption === 'none') {
            $transport->setAutoTls(false);
        }
        if ($smtp->encryption === 'starttls') {
            $transport->setRequireTls(true);
        }
        if ($smtp->username !== '') {
            $transport->setUsername($smtp->username);
            $transport->setPassword($smtp->password);
        }
        $transport->getStream()->setTimeout(15);

        return $transport;
    }
}
