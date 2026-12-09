<?php

namespace Tests\Fakes;

use App\Mail\Client\FetchedMessage;
use App\Mail\Client\FolderStatus;
use App\Mail\Client\MailClient;
use App\Mail\Client\MailConnectionException;
use App\Mail\Client\MailFolderInfo;
use DirectoryTree\ImapEngine\FileMessage;
use RuntimeException;

/**
 * In-memory IMAP server for tests: folders with increasing UIDs, flags, move and append.
 */
class FakeMailClient implements MailClient
{
    /** @var array<string, array{validity: int, next: int, messages: array<int, array{raw: string, flags: array<int, string>}>}> */
    public array $folders = [];

    public bool $failing = false;

    /** @var array<int, string> Calls that changed the server, for assertions. */
    public array $writes = [];

    /**
     * @param  array<string, string|null>  $roles  Folder path => role.
     */
    public function __construct(public array $roles = ['INBOX' => 'inbox', 'Sent' => 'sent', 'Archive' => 'archive', 'Trash' => 'trash', 'Drafts' => 'drafts'])
    {
        foreach (array_keys($roles) as $path) {
            $this->folders[$path] = ['validity' => 1, 'next' => 1, 'messages' => []];
        }
    }

    /**
     * Deliver a message to a folder and return its UID.
     *
     * @param  array<int, string>  $flags
     */
    public function deliver(string $folder, string $raw, array $flags = []): int
    {
        $this->ensure($folder);
        $uid = $this->folders[$folder]['next']++;
        $this->folders[$folder]['messages'][$uid] = ['raw' => $raw, 'flags' => $flags];

        return $uid;
    }

    /**
     * Build a simple RFC 822 message.
     *
     * @param  array<string, string>  $headers
     */
    public static function message(string $from, string $to, string $subject, string $body = 'Hallo', ?string $messageId = null, array $headers = [], ?string $html = null): string
    {
        $messageId ??= bin2hex(random_bytes(8)).'@example.test';
        $lines = [
            "From: {$from}",
            "To: {$to}",
            "Subject: {$subject}",
            'Date: Wed, 09 Dec 2026 10:00:00 +0100',
            "Message-ID: <{$messageId}>",
            'MIME-Version: 1.0',
        ];
        foreach ($headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }
        if ($html !== null) {
            $lines[] = 'Content-Type: multipart/alternative; boundary="b1"';

            return implode("\r\n", $lines)."\r\n\r\n--b1\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n{$body}\r\n--b1\r\nContent-Type: text/html; charset=utf-8\r\n\r\n{$html}\r\n--b1--\r\n";
        }
        $lines[] = 'Content-Type: text/plain; charset=utf-8';

        return implode("\r\n", $lines)."\r\n\r\n{$body}\r\n";
    }

    /** Simulate a server that renumbered a folder (UIDVALIDITY changed). */
    public function renumber(string $folder): void
    {
        $messages = array_values($this->folders[$folder]['messages']);
        $this->folders[$folder] = ['validity' => $this->folders[$folder]['validity'] + 1, 'next' => 1, 'messages' => []];
        foreach ($messages as $message) {
            $this->deliver($folder, $message['raw'], $message['flags']);
        }
    }

    public function testConnection(): void
    {
        $this->check();
    }

    public function folders(): array
    {
        $this->check();

        return array_map(fn (string $path) => new MailFolderInfo($path, '/', $this->roles[$path] ?? null), array_keys($this->folders));
    }

    public function status(string $folder): FolderStatus
    {
        $this->check();
        $this->ensure($folder);

        return new FolderStatus($this->folders[$folder]['validity'], $this->folders[$folder]['next']);
    }

    public function fetchSince(string $folder, int $afterUid, int $limit): iterable
    {
        $this->check();
        $this->ensure($folder);
        $uids = array_values(array_filter(array_keys($this->folders[$folder]['messages']), fn (int $uid) => $uid > $afterUid));
        sort($uids);
        $uids = $afterUid === 0 ? array_slice($uids, -$limit) : array_slice($uids, 0, $limit);

        foreach ($uids as $uid) {
            $message = $this->folders[$folder]['messages'][$uid];
            yield FetchedMessage::fromImapEngine(new FileMessage($message['raw']), $uid, $message['flags']);
        }
    }

    public function fetchFlags(string $folder, array $uids): array
    {
        $this->check();
        $flags = [];
        foreach ($uids as $uid) {
            if (isset($this->folders[$folder]['messages'][$uid])) {
                $flags[$uid] = $this->folders[$folder]['messages'][$uid]['flags'];
            }
        }

        return $flags;
    }

    public function setSeen(string $folder, array $uids, bool $seen): void
    {
        $this->check();
        foreach ($uids as $uid) {
            if (! isset($this->folders[$folder]['messages'][$uid])) {
                continue;
            }
            $flags = array_values(array_diff($this->folders[$folder]['messages'][$uid]['flags'], ['\\Seen']));
            if ($seen) {
                $flags[] = '\\Seen';
            }
            $this->folders[$folder]['messages'][$uid]['flags'] = $flags;
        }
        $this->writes[] = ($seen ? 'seen ' : 'unseen ').$folder.' '.implode(',', $uids);
    }

    public function move(string $folder, array $uids, string $target): void
    {
        $this->check();
        foreach ($uids as $uid) {
            if (! isset($this->folders[$folder]['messages'][$uid])) {
                continue;
            }
            $message = $this->folders[$folder]['messages'][$uid];
            unset($this->folders[$folder]['messages'][$uid]);
            $this->deliver($target, $message['raw'], $message['flags']);
        }
        $this->writes[] = "move {$folder} ".implode(',', $uids)." {$target}";
    }

    public function append(string $folder, string $rawMime, array $flags = []): void
    {
        $this->check();
        $this->deliver($folder, $rawMime, $flags);
        $this->writes[] = "append {$folder}";
    }

    public function uidsIn(string $folder): array
    {
        $this->check();

        return array_keys($this->folders[$folder]['messages'] ?? []);
    }

    public function uidsForMessageId(string $folder, string $messageId): array
    {
        $this->check();
        $uids = [];
        foreach ($this->folders[$folder]['messages'] ?? [] as $uid => $message) {
            if (str_contains($message['raw'], "Message-ID: <{$messageId}>")) {
                $uids[] = $uid;
            }
        }

        return $uids;
    }

    public function disconnect(): void {}

    private function ensure(string $folder): void
    {
        if (! isset($this->folders[$folder])) {
            throw new RuntimeException("Unknown folder {$folder}");
        }
    }

    private function check(): void
    {
        if ($this->failing) {
            throw new MailConnectionException('imap.example.test ist nicht erreichbar. Server und Port prüfen.');
        }
    }
}
