<?php

namespace App\Mail\Client;

/**
 * Everything Sietch does with an IMAP server. The app never talks to the IMAP library directly,
 * so tests can bind the in-memory FakeMailClient.
 */
interface MailClient
{
    /**
     * @throws MailConnectionException
     */
    public function testConnection(): void;

    /**
     * @return array<int, MailFolderInfo>
     */
    public function folders(): array;

    public function status(string $folder): FolderStatus;

    /**
     * Messages with a UID above `$afterUid`, oldest first. With `$afterUid = 0` only the newest
     * `$limit` messages are returned (initial import).
     *
     * @return iterable<FetchedMessage>
     */
    public function fetchSince(string $folder, int $afterUid, int $limit): iterable;

    /**
     * @param  array<int, int>  $uids
     * @return array<int, array<int, string>> Flags by UID; missing UIDs were deleted.
     */
    public function fetchFlags(string $folder, array $uids): array;

    /**
     * @param  array<int, int>  $uids
     */
    public function setSeen(string $folder, array $uids, bool $seen): void;

    /**
     * @param  array<int, int>  $uids
     */
    public function move(string $folder, array $uids, string $target): void;

    /**
     * @param  array<int, string>  $flags
     */
    public function append(string $folder, string $rawMime, array $flags = []): void;

    /**
     * @return array<int, int>
     */
    public function uidsIn(string $folder): array;

    /**
     * UIDs of the messages with this Message-ID (without angle brackets) in a folder.
     *
     * @return array<int, int>
     */
    public function uidsForMessageId(string $folder, string $messageId): array;

    public function disconnect(): void;
}
