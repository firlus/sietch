<?php

namespace Tests\Fakes;

use App\Mail\Client\MailClient;
use App\Mail\Client\MailClientFactory;
use App\Mail\Client\MailServerSettings;

/**
 * Hands out one FakeMailClient per server and user, so a test can deliver mail and sync it.
 */
class FakeMailClientFactory extends MailClientFactory
{
    /** @var array<string, FakeMailClient> */
    public array $clients = [];

    public function make(MailServerSettings $imap): MailClient
    {
        return $this->for($imap->host, $imap->username);
    }

    public function for(string $host, string $username): FakeMailClient
    {
        return $this->clients["{$username}@{$host}"] ??= new FakeMailClient;
    }
}
