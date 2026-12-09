<?php

namespace App\Mail\Client;

/**
 * Creates the MailClient for a server. Bound in the container so tests can swap in fakes.
 */
class MailClientFactory
{
    public function make(MailServerSettings $imap): MailClient
    {
        return new ImapEngineClient($imap);
    }
}
