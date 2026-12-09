<?php

namespace App\Mail\Client;

use Carbon\CarbonImmutable;
use DirectoryTree\ImapEngine\Address;
use DirectoryTree\ImapEngine\Attachment;
use DirectoryTree\ImapEngine\MessageInterface;
use Throwable;

/**
 * A message as read from the server, independent of the IMAP library.
 */
final readonly class FetchedMessage
{
    /**
     * @param  array<int, string>  $references
     * @param  array<int, MailAddress>  $to
     * @param  array<int, MailAddress>  $cc
     * @param  array<int, MailAddress>  $bcc
     * @param  array<int, MailAddress>  $replyTo
     * @param  array<int, string>  $deliveredTo
     * @param  array<int, FetchedAttachment>  $attachments
     * @param  array<int, string>  $flags
     */
    public function __construct(
        public int $uid,
        public ?string $messageId,
        public ?string $inReplyTo,
        public array $references,
        public string $subject,
        public ?MailAddress $from,
        public array $to,
        public array $cc,
        public array $bcc,
        public array $replyTo,
        public array $deliveredTo,
        public ?CarbonImmutable $date,
        public ?string $textBody,
        public ?string $htmlBody,
        public array $attachments,
        public array $flags,
        public int $size,
    ) {}

    /**
     * @param  array<int, string>  $flags
     */
    public static function fromImapEngine(MessageInterface $message, int $uid, array $flags): self
    {
        $addresses = fn (array $list) => array_values(array_map(fn (Address $address) => new MailAddress(strtolower($address->email()), $address->name()), array_filter($list, fn ($item) => $item instanceof Address && $item->email() !== '')));
        $header = function (string $name) use ($message): ?string {
            try {
                $value = $message->header($name)?->getRawValue();
            } catch (Throwable) {
                return null;
            }

            return $value === null || trim($value) === '' ? null : trim($value);
        };
        $ids = fn (?string $value) => $value === null ? [] : array_values(array_filter(array_map(fn ($id) => trim($id, " <>\t\r\n"), preg_split('/\s+|,/', $value) ?: [])));

        $from = $message->from();
        $date = null;
        try {
            $date = $message->date()?->toImmutable();
        } catch (Throwable) {
            $date = null;
        }

        return new self(
            uid: $uid,
            messageId: ($id = $message->messageId()) ? trim($id, '<> ') : null,
            inReplyTo: $ids($header('In-Reply-To'))[0] ?? null,
            references: $ids($header('References')),
            subject: trim((string) $message->subject()),
            from: $from && $from->email() !== '' ? new MailAddress(strtolower($from->email()), $from->name()) : null,
            to: $addresses($message->to()),
            cc: $addresses($message->cc()),
            bcc: $addresses($message->bcc()),
            replyTo: $addresses($message->addresses('Reply-To')),
            deliveredTo: array_values(array_filter(array_map(fn ($value) => strtolower(trim((string) $value, '<> ')), [$header('Delivered-To'), $header('X-Original-To')]))),
            date: $date ? CarbonImmutable::instance($date) : null,
            textBody: $message->text(),
            htmlBody: $message->html(),
            attachments: array_values(array_map(fn (Attachment $attachment) => new FetchedAttachment(
                filename: $attachment->filename() ?? 'anhang'.($attachment->extension() ? '.'.$attachment->extension() : ''),
                mimeType: $attachment->contentType(),
                size: strlen($attachment->contents()),
                contentId: $attachment->contentId() ? trim($attachment->contentId(), '<>') : null,
                inline: $attachment->contentDisposition() === 'inline',
                contents: fn () => $attachment->contents(),
            ), $message->attachments())),
            flags: $flags,
            size: (int) $message->size(),
        );
    }
}
