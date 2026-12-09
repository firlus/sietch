<?php

namespace App\Actions\Mail;

use App\Mail\Client\FetchedMessage;
use App\Mail\Client\MailClient;
use App\Mail\Client\MailClientFactory;
use App\Mail\Client\MailConnectionException;
use App\Models\Mail;
use App\Models\MailAttachment;
use App\Models\Mailbox;
use App\Models\MailFolder;
use App\Support\Actor;
use App\Support\LiveUpdates;
use App\Support\MailProjectResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Pulls new mail and flag changes from a mailbox's IMAP server: UID-based and incremental per
 * folder, deduplicated by Message-ID, resilient to UIDVALIDITY changes. Errors are stored on the
 * mailbox instead of thrown.
 */
class SyncMailbox
{
    /** Newest messages per folder on the first sync. */
    public const INITIAL_LIMIT = 500;

    /** Messages per incremental block. */
    public const BLOCK = 100;

    /** How many of the newest messages per folder get their flags re-checked. */
    public const FLAG_WINDOW = 300;

    public function __construct(
        private readonly MailClientFactory $clients,
        private readonly MailProjectResolver $projects,
    ) {}

    /**
     * @return int Number of new mails.
     */
    public function handle(Mailbox $mailbox): int
    {
        $client = $this->clients->make($mailbox->imapSettings());
        $created = [];

        try {
            foreach ($this->folders($mailbox, $client) as $folder) {
                array_push($created, ...$this->syncFolder($mailbox, $client, $folder));
            }
            $mailbox->forceFill(['last_synced_at' => now(), 'last_error' => null])->save();
        } catch (MailConnectionException $exception) {
            $mailbox->forceFill(['last_error' => $exception->getMessage()])->save();
        } finally {
            $client->disconnect();
        }

        $projectIds = array_values(array_unique(array_filter(array_map(fn (Mail $mail) => $mail->project_id, $created))));
        LiveUpdates::publish($mailbox->user_id, Mail::TYPE, $mailbox->id, 'synced', $projectIds);

        return count($created);
    }

    /**
     * Known folders by role, synced ones in the order inbox, archive, sent (so moves between
     * inbox and archive resolve within one run).
     *
     * @return array<int, MailFolder>
     */
    private function folders(Mailbox $mailbox, MailClient $client): array
    {
        $seen = [];
        foreach ($client->folders() as $info) {
            if ($info->role === null || isset($seen[$info->role])) {
                continue;
            }
            $seen[$info->role] = MailFolder::query()->firstOrCreate(['mailbox_id' => $mailbox->id, 'name' => $info->path], ['role' => $info->role]);
            if ($seen[$info->role]->role !== $info->role) {
                $seen[$info->role]->update(['role' => $info->role]);
            }
        }

        return array_values(array_filter([$seen['inbox'] ?? null, $seen['archive'] ?? null, $seen['sent'] ?? null]));
    }

    /**
     * @return array<int, Mail>
     */
    private function syncFolder(Mailbox $mailbox, MailClient $client, MailFolder $folder): array
    {
        $status = $client->status($folder->name);
        if ($folder->uid_validity !== 0 && $folder->uid_validity !== $status->uidValidity) {
            Mail::withTrashed()->where('mail_folder_id', $folder->id)->update(['uid' => null]);
            $folder->last_uid = 0;
        }
        $folder->uid_validity = $status->uidValidity;

        $created = [];
        $limit = $folder->last_uid === 0 ? self::INITIAL_LIMIT : self::BLOCK;
        do {
            $count = 0;
            foreach ($client->fetchSince($folder->name, $folder->last_uid, $limit) as $message) {
                $count++;
                $mail = $this->import($mailbox, $folder, $message);
                if ($mail !== null) {
                    $created[] = $mail;
                }
                $folder->last_uid = max($folder->last_uid, $message->uid);
            }
            $continue = $limit === self::BLOCK && $count === self::BLOCK;
            $limit = self::BLOCK;
        } while ($continue);

        $this->reconcileFlags($client, $folder);
        $folder->synced_at = now();
        $folder->save();

        return $created;
    }

    /**
     * Store a new message, or attach a known one (same Message-ID) to this folder.
     */
    private function import(Mailbox $mailbox, MailFolder $folder, FetchedMessage $message): ?Mail
    {
        $existing = Mail::withTrashed()
            ->where('mailbox_id', $mailbox->id)
            ->when(
                $message->messageId !== null,
                fn ($query) => $query->where('message_id', $message->messageId),
                fn ($query) => $query->where('mail_folder_id', $folder->id)->where('uid', $message->uid),
            )
            ->first();
        $isRead = in_array('\\Seen', $message->flags, true);

        if ($existing !== null) {
            if ($existing->trashed()) {
                return null;
            }
            $existing->forceFill([
                'mail_folder_id' => $folder->id,
                'uid' => $message->uid,
                'is_read' => $folder->role === 'sent' ? true : $isRead,
                'is_archived' => $folder->role === 'archive' ? true : ($folder->role === 'inbox' ? false : $existing->is_archived),
            ]);
            if ($existing->isDirty()) {
                Mail::withTrashed()->where('mail_folder_id', $folder->id)->where('uid', $message->uid)->whereKeyNot($existing->id)->update(['uid' => null]);
                $existing->save();
            }

            return null;
        }

        return DB::transaction(function () use ($mailbox, $folder, $message, $isRead) {
            $mail = new Mail([
                'mailbox_id' => $mailbox->id,
                'mail_folder_id' => $folder->id,
                'uid' => $message->uid,
                'message_id' => $message->messageId,
                'in_reply_to' => $message->inReplyTo,
                'references' => $message->references,
                'thread_key' => Mail::threadKeyFor($message->messageId, $message->inReplyTo, $message->references),
                'subject' => Str::limit($message->subject, 250, ''),
                'from_name' => Str::limit($message->from?->name ?? '', 250, ''),
                'from_email' => Str::limit($message->from?->email ?? '', 250, ''),
                'to' => array_map(fn ($address) => $address->toArray(), $message->to),
                'cc' => array_map(fn ($address) => $address->toArray(), $message->cc),
                'bcc' => array_map(fn ($address) => $address->toArray(), $message->bcc),
                'reply_to' => array_map(fn ($address) => $address->toArray(), $message->replyTo),
                'delivered_to' => $message->deliveredTo,
                'date' => $message->date ?? now(),
                'snippet' => Mail::snippetFor($message->textBody, $message->htmlBody),
                'text_body' => $message->textBody,
                'html_body' => $message->htmlBody,
                'has_attachments' => collect($message->attachments)->contains(fn ($attachment) => ! $attachment->inline),
                'size' => $message->size,
                'is_read' => $folder->role === 'sent' ? true : $isRead,
                'is_archived' => $folder->role === 'archive',
                'direction' => $folder->role === 'sent' ? 'out' : 'in',
            ]);
            $mail->user_id = $mailbox->user_id;
            $assignment = $this->projects->resolve($mailbox, $mail);
            $mail->project_id = $assignment['project_id'];
            $mail->project_source = $assignment['source'];
            $mail->save();

            foreach ($message->attachments as $attachment) {
                $stored = $mail->attachments()->create([
                    'filename' => Str::limit($attachment->filename, 250, ''),
                    'mime_type' => Str::limit($attachment->mimeType, 250, ''),
                    'size' => $attachment->size,
                    'content_id' => $attachment->contentId,
                    'inline' => $attachment->inline,
                ]);
                if ($attachment->size <= MailAttachment::MAX_BYTES) {
                    $path = "mail/{$mailbox->id}/{$mail->id}/{$stored->id}";
                    Storage::disk('local')->put($path, $attachment->contents());
                    $stored->update(['path' => $path]);
                }
            }

            $mail->recordActivity(Actor::system($mailbox->user, $mailbox->name), $mail->direction === 'out' ? 'sent' : 'received');

            return $mail;
        });
    }

    /**
     * Take over read flags set elsewhere; a message gone from the inbox was archived (or deleted)
     * in another client.
     */
    private function reconcileFlags(MailClient $client, MailFolder $folder): void
    {
        $mails = Mail::query()->where('mail_folder_id', $folder->id)->whereNotNull('uid')->orderByDesc('uid')->limit(self::FLAG_WINDOW)->get();
        if ($mails->isEmpty()) {
            return;
        }

        $flags = $client->fetchFlags($folder->name, $mails->pluck('uid')->all());
        foreach ($mails as $mail) {
            if (! array_key_exists((int) $mail->uid, $flags)) {
                $mail->forceFill(['uid' => null, 'is_archived' => $folder->role === 'inbox' ? true : $mail->is_archived])->save();

                continue;
            }
            $isRead = in_array('\\Seen', $flags[(int) $mail->uid], true) || $folder->role === 'sent';
            if ($mail->is_read !== $isRead) {
                $mail->forceFill(['is_read' => $isRead])->save();
            }
        }
    }
}
