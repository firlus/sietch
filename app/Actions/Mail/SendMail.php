<?php

namespace App\Actions\Mail;

use App\Actions\Projects\ProjectRules;
use App\Jobs\SendMailJob;
use App\Models\Mail;
use App\Models\MailAttachment;
use App\Models\Mailbox;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SendMail
{
    /** Seconds the user has to undo sending from the web UI. */
    public const UNDO_SECONDS = 10;

    /**
     * Write a mail: it is stored right away as outgoing mail (in the conversation and the project
     * of the mail it answers) and sent by SendMailJob, after the undo window unless $delay is off.
     *
     * @param  array{mailbox_id?: string, to?: array<int, string>, cc?: array<int, string>, bcc?: array<int, string>, subject?: string, body?: string, reply_to_id?: string|null, forward_id?: string|null, project_id?: string|null}  $input
     * @param  array<int, UploadedFile>  $files
     */
    public function handle(Actor $actor, array $input, array $files = [], bool $delay = true): Mail
    {
        $user = $actor->user;
        foreach (['to', 'cc', 'bcc'] as $field) {
            $input[$field] = array_values(array_filter(array_map(fn ($address) => strtolower(trim((string) $address)), (array) ($input[$field] ?? [])), fn (string $address) => $address !== ''));
        }
        $ownMail = Rule::exists('mails', 'id')->where('user_id', $user->id)->whereNull('deleted_at');
        $data = Validator::make([...$input, 'files' => $files], [
            'mailbox_id' => ['required', 'string', Rule::exists('mailboxes', 'id')->where('user_id', $user->id)],
            'to' => ['required', 'array', 'min:1', 'max:100'],
            'to.*' => ['email:rfc'],
            'cc' => ['array', 'max:100'],
            'cc.*' => ['email:rfc'],
            'bcc' => ['array', 'max:100'],
            'bcc.*' => ['email:rfc'],
            'subject' => ['nullable', 'string', 'max:250'],
            'body' => ['nullable', 'string', 'max:200000'],
            'reply_to_id' => ['nullable', 'string', $ownMail],
            'forward_id' => ['nullable', 'string', $ownMail],
            'project_id' => ['nullable', 'string', ProjectRules::ownedProject($user)],
            'files' => ['array', 'max:20'],
            'files.*' => ['file'],
        ], [
            'to.required' => 'Gib mindestens einen Empfänger an.',
            'to.min' => 'Gib mindestens einen Empfänger an.',
            'mailbox_id.exists' => 'Dieses Postfach gibt es nicht.',
            '*.email' => 'Keine gültige Adresse: :input',
        ])->validate();

        $source = isset($data['reply_to_id']) ? Mail::query()->find($data['reply_to_id']) : null;
        $forwarded = isset($data['forward_id']) ? Mail::query()->with('attachments')->find($data['forward_id']) : null;
        $copied = $forwarded?->attachments->filter(fn (MailAttachment $attachment) => $attachment->path !== null && ! $attachment->inline) ?? collect();
        $total = collect($files)->sum(fn (UploadedFile $file) => $file->getSize()) + $copied->sum('size');
        if ($total > MailAttachment::MAX_BYTES) {
            throw ValidationException::withMessages(['files' => 'Anhänge sind zusammen größer als 25 MB.']);
        }

        $mailbox = Mailbox::query()->findOrFail($data['mailbox_id']);
        $body = (string) ($data['body'] ?? '');
        $domain = Str::after($mailbox->email, '@') ?: 'sietch.local';
        $messageId = strtolower((string) Str::ulid()).'@'.$domain;
        $references = $source ? array_values(array_filter([...($source->references ?? []), $source->message_id])) : [];
        $projectId = array_key_exists('project_id', $data) && $data['project_id'] !== null ? $data['project_id'] : ($source ?? $forwarded)?->project_id;

        $mail = DB::transaction(function () use ($actor, $user, $data, $mailbox, $body, $messageId, $source, $references, $projectId, $files, $copied) {
            $mail = new Mail([
                'mailbox_id' => $mailbox->id,
                'message_id' => $messageId,
                'in_reply_to' => $source?->message_id,
                'references' => $references,
                'thread_key' => $source?->thread_key ?? Mail::threadKeyFor($messageId, null, []),
                'subject' => (string) ($data['subject'] ?? ''),
                'from_name' => $mailbox->name,
                'from_email' => $mailbox->email,
                'to' => array_map(fn (string $email) => ['name' => null, 'email' => $email], $data['to']),
                'cc' => array_map(fn (string $email) => ['name' => null, 'email' => $email], $data['cc'] ?? []),
                'bcc' => array_map(fn (string $email) => ['name' => null, 'email' => $email], $data['bcc'] ?? []),
                'reply_to' => [],
                'delivered_to' => [],
                'date' => now(),
                'snippet' => Mail::snippetFor($body, null),
                'text_body' => $body,
                'html_body' => (string) Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false]),
                'has_attachments' => $files !== [] || $copied->isNotEmpty(),
                'size' => strlen($body),
                'is_read' => true,
                'is_archived' => false,
                'direction' => 'out',
                'send_status' => 'queued',
            ]);
            $mail->user_id = $user->id;
            $mail->project_id = $projectId;
            $mail->project_source = $projectId === null ? null : ($source !== null && $source->project_id === $projectId ? 'thread' : 'manual');
            $mail->save();

            foreach ($files as $file) {
                $attachment = $mail->attachments()->create(['filename' => Str::limit($file->getClientOriginalName(), 250, ''), 'mime_type' => $file->getMimeType(), 'size' => $file->getSize(), 'inline' => false]);
                $attachment->update(['path' => $file->storeAs("mail/{$mailbox->id}/{$mail->id}", $attachment->id, 'local')]);
            }
            foreach ($copied as $original) {
                $attachment = $mail->attachments()->create(['filename' => $original->filename, 'mime_type' => $original->mime_type, 'size' => $original->size, 'inline' => false]);
                $path = "mail/{$mailbox->id}/{$mail->id}/{$attachment->id}";
                Storage::disk('local')->copy($original->path, $path);
                $attachment->update(['path' => $path]);
            }

            $mail->recordActivity($actor, 'sent');

            return $mail;
        });

        $delay ? SendMailJob::dispatch($mail->id)->delay(now()->addSeconds(self::UNDO_SECONDS)) : SendMailJob::dispatchSync($mail->id);
        LiveUpdates::publish($user->id, Mail::TYPE, $mail->id, 'created', array_filter([$mail->project_id]));

        return $mail->refresh();
    }
}
