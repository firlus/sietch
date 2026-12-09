<?php

namespace App\Jobs;

use App\Mail\Client\MailClientFactory;
use App\Mail\Client\SmtpSender;
use App\Models\Mail;
use App\Models\MailAttachment;
use App\Support\LiveUpdates;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Sends a mail written in Sietch over SMTP and files a copy in the server's Sent folder.
 */
class SendMailJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public string $mailId) {}

    public function handle(SmtpSender $sender, MailClientFactory $clients): void
    {
        $claimed = Mail::query()->whereKey($this->mailId)->where('send_status', 'queued')->update(['send_status' => 'sending']);
        if ($claimed === 0) {
            return;
        }
        $mail = Mail::query()->with(['mailbox', 'attachments'])->findOrFail($this->mailId);
        $email = self::build($mail);

        try {
            $sender->send($mail->mailbox->smtpSettings(), $email);
        } catch (Throwable $exception) {
            $mail->forceFill(['send_status' => 'failed', 'send_error' => $exception->getMessage()])->save();
            LiveUpdates::publish($mail->user_id, Mail::TYPE, $mail->id, 'updated', array_filter([$mail->project_id]));

            return;
        }

        $mail->forceFill(['send_status' => 'sent', 'send_error' => null])->save();
        LiveUpdates::publish($mail->user_id, Mail::TYPE, $mail->id, 'updated', array_filter([$mail->project_id]));

        $sent = $mail->mailbox->folders()->where('role', 'sent')->value('name');
        if ($sent === null) {
            return;
        }
        try {
            $client = $clients->make($mail->mailbox->imapSettings());
            $client->append($sent, $email->toString(), ['\\Seen']);
            $client->disconnect();
        } catch (Throwable $exception) {
            Log::warning('Could not file sent mail', ['mail' => $mail->id, 'error' => $exception->getMessage()]);
        }
    }

    /**
     * The MIME message: Markdown source as text part, rendered HTML, attachments and thread headers.
     */
    public static function build(Mail $mail): Email
    {
        $email = (new Email)
            ->from(new Address($mail->mailbox->email, $mail->mailbox->name))
            ->to(...array_map(fn (array $address) => new Address($address['email']), $mail->to ?? []))
            ->subject($mail->subject)
            ->text((string) $mail->text_body)
            ->html((string) $mail->html_body)
            ->date($mail->date ?? now());
        if ($mail->cc) {
            $email->cc(...array_map(fn (array $address) => new Address($address['email']), $mail->cc));
        }
        if ($mail->bcc) {
            $email->bcc(...array_map(fn (array $address) => new Address($address['email']), $mail->bcc));
        }
        $headers = $email->getHeaders();
        $headers->addIdHeader('Message-ID', $mail->message_id);
        if ($mail->in_reply_to) {
            $headers->addIdHeader('In-Reply-To', $mail->in_reply_to);
        }
        if ($mail->references) {
            $headers->addIdHeader('References', $mail->references);
        }
        foreach ($mail->attachments as $attachment) {
            /** @var MailAttachment $attachment */
            if ($attachment->path !== null) {
                $email->attach(Storage::disk('local')->get($attachment->path), $attachment->filename, $attachment->mime_type);
            }
        }

        return $email;
    }
}
