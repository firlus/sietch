<?php

namespace App\Mcp\Tools\Mailboxes;

use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * The writable mailbox fields shared by mailboxes_create and mailboxes_update.
 */
final class MailboxSchema
{
    /**
     * @return array<string, mixed>
     */
    public static function fields(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Display name, e.g. "Privat" or "Arbeit".'),
            'email' => $schema->string()->description('Sender address.'),
            'from_name' => $schema->string()->description('Sender name shown to recipients.')->nullable(),
            'imap_host' => $schema->string(),
            'imap_port' => $schema->integer()->description('993 with ssl, 143 with starttls.'),
            'imap_encryption' => $schema->string()->enum(['ssl', 'starttls', 'none']),
            'imap_username' => $schema->string(),
            'imap_password' => $schema->string()->description('Write-only. On update, omit to keep the stored password.'),
            'smtp_host' => $schema->string(),
            'smtp_port' => $schema->integer()->description('465 with ssl, 587 with starttls.'),
            'smtp_encryption' => $schema->string()->enum(['ssl', 'starttls', 'none']),
            'smtp_username' => $schema->string()->description('Defaults to the IMAP username.')->nullable(),
            'smtp_password' => $schema->string()->description('Write-only. Defaults to the IMAP password.')->nullable(),
            'default_project' => $schema->string()->description('Project ID or exact name for mail without a matching rule; null = inbox.')->nullable(),
            'sync_enabled' => $schema->boolean(),
        ];
    }
}
