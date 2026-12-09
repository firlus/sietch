<?php

namespace App\Mail\Client;

use DirectoryTree\ImapEngine\FolderInterface;
use DirectoryTree\ImapEngine\Mailbox;
use DirectoryTree\ImapEngine\MessageInterface;
use Throwable;

/**
 * MailClient on top of directorytree/imapengine.
 */
class ImapEngineClient implements MailClient
{
    private ?Mailbox $mailbox = null;

    public function __construct(private readonly MailServerSettings $settings) {}

    public function testConnection(): void
    {
        $this->guard(fn () => $this->mailbox()->inbox());
    }

    public function folders(): array
    {
        return $this->guard(fn () => $this->mailbox()->folders()->get()->map(fn (FolderInterface $folder) => new MailFolderInfo(
            $folder->path(),
            $folder->delimiter(),
            MailFolderInfo::roleFor($folder->path(), $folder->flags()),
        ))->values()->all());
    }

    public function status(string $folder): FolderStatus
    {
        return $this->guard(function () use ($folder) {
            $status = $this->folder($folder)->status();

            return new FolderStatus((int) ($status['UIDVALIDITY'] ?? 0), (int) ($status['UIDNEXT'] ?? 0));
        });
    }

    public function fetchSince(string $folder, int $afterUid, int $limit): iterable
    {
        $uids = $this->guard(fn () => $this->folder($folder)->messages()->uid($afterUid + 1, INF)->uids()->filter(fn (int $uid) => $uid > $afterUid)->sort()->values());
        if ($afterUid === 0) {
            $uids = $uids->slice(-$limit)->values();
        } else {
            $uids = $uids->take($limit);
        }

        foreach ($uids->chunk(25) as $chunk) {
            $messages = $this->guard(fn () => $this->folder($folder)->messages()->uid($chunk->values()->all())->withHeaders()->withBody()->withFlags()->withSize()->get());
            foreach ($messages->sortBy(fn (MessageInterface $message) => $message->uid()) as $message) {
                yield FetchedMessage::fromImapEngine($message, $message->uid(), $message->flags());
            }
        }
    }

    public function fetchFlags(string $folder, array $uids): array
    {
        if ($uids === []) {
            return [];
        }

        return $this->guard(function () use ($folder, $uids) {
            $flags = [];
            foreach (array_chunk($uids, 200) as $chunk) {
                foreach ($this->folder($folder)->messages()->uid($chunk)->withFlags()->get() as $message) {
                    $flags[$message->uid()] = $message->flags();
                }
            }

            return $flags;
        });
    }

    public function setSeen(string $folder, array $uids, bool $seen): void
    {
        if ($uids === []) {
            return;
        }
        $this->guard(fn () => $this->folder($folder)->messages()->uid($uids)->flag('\\Seen', $seen ? '+' : '-'));
    }

    public function move(string $folder, array $uids, string $target): void
    {
        if ($uids === []) {
            return;
        }
        $this->guard(fn () => $this->folder($folder)->messages()->uid($uids)->move($target, true));
    }

    public function append(string $folder, string $rawMime, array $flags = []): void
    {
        $this->guard(fn () => $this->folder($folder)->messages()->append($rawMime, $flags));
    }

    public function uidsIn(string $folder): array
    {
        return $this->guard(fn () => $this->folder($folder)->messages()->uids()->all());
    }

    public function uidsForMessageId(string $folder, string $messageId): array
    {
        return $this->guard(fn () => $this->folder($folder)->messages()->messageId($messageId)->uids()->all());
    }

    public function disconnect(): void
    {
        try {
            $this->mailbox?->disconnect();
        } catch (Throwable) {
            // The connection is gone anyway.
        }
        $this->mailbox = null;
    }

    private function folder(string $path): FolderInterface
    {
        $folder = $this->mailbox()->folders()->findOrFail($path);
        $folder->select(true);

        return $folder;
    }

    private function mailbox(): Mailbox
    {
        if ($this->mailbox !== null) {
            return $this->mailbox;
        }

        $mailbox = new Mailbox([
            'host' => $this->settings->host,
            'port' => $this->settings->port,
            'encryption' => match ($this->settings->encryption) {
                'ssl' => 'ssl',
                'starttls' => 'starttls',
                default => '',
            },
            'username' => $this->settings->username,
            'password' => $this->settings->password,
            'timeout' => 15,
        ]);

        try {
            $mailbox->connect();
        } catch (Throwable $exception) {
            throw MailConnectionException::from($exception, $this->settings->host);
        }

        return $this->mailbox = $mailbox;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function guard(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (MailConnectionException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->disconnect();

            throw MailConnectionException::from($exception, $this->settings->host);
        }
    }
}
