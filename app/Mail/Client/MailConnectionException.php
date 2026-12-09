<?php

namespace App\Mail\Client;

use RuntimeException;
use Throwable;

/**
 * A mail server could not be reached or refused the login. The message is shown to the user.
 */
class MailConnectionException extends RuntimeException
{
    public static function from(Throwable $previous, string $server): self
    {
        $detail = $previous->getMessage();
        $message = match (true) {
            str_contains(strtolower($detail), 'auth') || str_contains(strtolower($detail), 'login') || str_contains(strtolower($detail), 'credentials') => "Anmeldung bei {$server} fehlgeschlagen. Benutzer und Passwort prüfen.",
            str_contains(strtolower($detail), 'certificate') || str_contains(strtolower($detail), 'ssl') || str_contains(strtolower($detail), 'tls') => "Verschlüsselte Verbindung zu {$server} fehlgeschlagen. Port und Verschlüsselung prüfen.",
            default => "{$server} ist nicht erreichbar. Server und Port prüfen.",
        };

        return new self($message, 0, $previous);
    }
}
