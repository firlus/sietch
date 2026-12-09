<?php

namespace App\Mail\Client;

/**
 * Connection data of one IMAP or SMTP server.
 */
final readonly class MailServerSettings
{
    /**
     * @param  'ssl'|'starttls'|'none'  $encryption
     */
    public function __construct(
        public string $host,
        public int $port,
        public string $encryption,
        public string $username,
        public string $password,
    ) {}
}
