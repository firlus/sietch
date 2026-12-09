<?php

namespace App\Mail\Client;

/**
 * One folder of a mailbox and its role (inbox, sent, archive, trash, drafts, junk or none).
 */
final readonly class MailFolderInfo
{
    public function __construct(
        public string $path,
        public string $delimiter,
        public ?string $role,
    ) {}

    /**
     * The role from IMAP special-use flags, with a fallback on common folder names.
     *
     * @param  array<int, string>  $flags
     */
    public static function roleFor(string $path, array $flags): ?string
    {
        $flags = array_map('strtolower', $flags);
        foreach (['sent', 'archive', 'trash', 'drafts', 'junk'] as $role) {
            if (in_array('\\'.$role, $flags, true)) {
                return $role;
            }
        }
        if (in_array('\\all', $flags, true)) {
            return null;
        }

        $name = strtolower(trim((string) preg_replace('/^inbox[.\/]/i', '', $path)));

        return match (true) {
            strtolower($path) === 'inbox' => 'inbox',
            in_array($name, ['sent', 'sent items', 'sent messages', 'gesendet', 'gesendete elemente', 'gesendete objekte'], true) => 'sent',
            in_array($name, ['archive', 'archiv', 'archives'], true) => 'archive',
            in_array($name, ['trash', 'deleted', 'deleted items', 'deleted messages', 'papierkorb', 'gelöschte elemente', 'gelöschte objekte'], true) => 'trash',
            in_array($name, ['drafts', 'entwürfe'], true) => 'drafts',
            in_array($name, ['junk', 'spam', 'junk-e-mail'], true) => 'junk',
            default => null,
        };
    }
}
