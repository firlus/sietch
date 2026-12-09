<?php

namespace App\Jobs;

use App\Mail\Client\MailClient;
use App\Mail\Client\MailClientFactory;
use App\Mail\Client\MailConnectionException;
use App\Models\Mail;
use App\Models\MailFolder;
use App\Support\LiveUpdates;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Writes a change made in Sietch back to the IMAP server: read state or a move between folders
 * (archive, inbox, trash). The database already holds the new state.
 */
class PushMailChangeJob implements ShouldQueue
{
    use Queueable;

    public const SEEN = 'seen';

    public const UNSEEN = 'unseen';

    public const MOVE = 'move';

    public int $tries = 3;

    /**
     * @param  array<int, string>  $mailIds
     * @param  string|null  $targetRole  For moves: inbox, archive or trash.
     */
    public function __construct(public array $mailIds, public string $operation, public ?string $targetRole = null) {}

    public function handle(MailClientFactory $clients): void
    {
        $mails = Mail::withTrashed()->with(['mailbox', 'folder'])->whereIn('id', $this->mailIds)->get();

        foreach ($mails->groupBy('mailbox_id') as $mailboxMails) {
            $mailbox = $mailboxMails->first()->mailbox;
            $client = $clients->make($mailbox->imapSettings());
            try {
                foreach ($mailboxMails as $mail) {
                    $this->push($client, $mail);
                }
            } catch (MailConnectionException $exception) {
                $mailbox->forceFill(['last_error' => $exception->getMessage()])->save();
                LiveUpdates::publish($mailbox->user_id, 'mailbox', $mailbox->id, 'failed');
            } finally {
                $client->disconnect();
            }
        }
    }

    private function push(MailClient $client, Mail $mail): void
    {
        $folder = $mail->folder;
        if ($folder === null) {
            return;
        }
        $uids = $mail->uid !== null ? [(int) $mail->uid] : ($mail->message_id ? $client->uidsForMessageId($folder->name, $mail->message_id) : []);
        if ($uids === []) {
            return;
        }

        if ($this->operation === self::SEEN || $this->operation === self::UNSEEN) {
            $client->setSeen($folder->name, $uids, $this->operation === self::SEEN);

            return;
        }

        $target = MailFolder::query()->where('mailbox_id', $mail->mailbox_id)->where('role', $this->targetRole)->first();
        if ($target === null || $target->id === $folder->id) {
            return;
        }
        $client->move($folder->name, $uids, $target->name);
        $mail->forceFill(['mail_folder_id' => $target->id, 'uid' => null])->save();
    }
}
