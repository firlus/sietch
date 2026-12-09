<?php

namespace App\Mail\Client;

/**
 * A mail address with an optional display name.
 */
final readonly class MailAddress
{
    public function __construct(
        public string $email,
        public string $name = '',
    ) {}

    /**
     * @return array{email: string, name: string}
     */
    public function toArray(): array
    {
        return ['email' => $this->email, 'name' => $this->name];
    }
}
