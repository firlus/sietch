<?php

namespace App\Actions\Mail;

use App\Models\Mail;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Validation\ValidationException;

class CancelSendMail
{
    /**
     * Undo sending while the mail still waits in the queue: it is removed completely.
     *
     * @return array{to: array<int, string>, cc: array<int, string>, bcc: array<int, string>, subject: string, body: string, mailbox_id: string} The draft, so it can be reopened.
     */
    public function handle(Actor $actor, Mail $mail): array
    {
        $claimed = Mail::query()->whereKey($mail->id)->where('send_status', 'queued')->update(['send_status' => 'canceled']);
        if ($claimed === 0) {
            throw ValidationException::withMessages(['mail' => 'Die Mail ist bereits unterwegs.']);
        }

        $draft = [
            'mailbox_id' => $mail->mailbox_id,
            'to' => array_column($mail->to ?? [], 'email'),
            'cc' => array_column($mail->cc ?? [], 'email'),
            'bcc' => array_column($mail->bcc ?? [], 'email'),
            'subject' => $mail->subject,
            'body' => (string) $mail->text_body,
        ];
        $mail->forceDelete();
        LiveUpdates::publish($actor->user->id, Mail::TYPE, $mail->id, 'deleted', array_filter([$mail->project_id]));

        return $draft;
    }
}
