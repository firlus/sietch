<?php

namespace App\Support;

use App\Models\Mail;
use App\Models\Mailbox;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Pre-filled replies and forwards: recipients, subject without doubled prefixes and the quoted text.
 */
final class MailDraft
{
    public const MODES = ['reply', 'reply-all', 'forward'];

    /**
     * @return array{mailbox_id: string, to: array<int, string>, cc: array<int, string>, subject: string, body: string, reply_to_id: string|null, forward_id: string|null, project_id: string|null}
     */
    public static function for(User $user, Mail $source, string $mode): array
    {
        $own = Mailbox::query()->ownedBy($user)->pluck('email')->map(fn (string $email) => strtolower($email))->all();
        $notOwn = fn (array $addresses) => array_values(array_unique(array_filter(array_map(fn (array $address) => strtolower((string) ($address['email'] ?? '')), $addresses), fn (string $email) => $email !== '' && ! in_array($email, $own, true))));

        $to = [];
        $cc = [];
        if ($mode !== 'forward') {
            if ($source->direction === 'out') {
                $to = $notOwn($source->to ?? []);
            } else {
                $to = $notOwn($source->reply_to ?: [['email' => $source->from_email]]);
            }
            if ($mode === 'reply-all') {
                $others = $notOwn([...($source->direction === 'out' ? [] : ($source->to ?? [])), ...($source->cc ?? [])]);
                $cc = array_values(array_diff($others, $to));
            }
        }

        return [
            'mailbox_id' => $source->mailbox_id,
            'to' => $to,
            'cc' => $cc,
            'subject' => self::subject($source->subject, $mode === 'forward' ? 'Fwd' : 'Re'),
            'body' => $mode === 'forward' ? self::forwardQuote($source) : self::replyQuote($source),
            'reply_to_id' => $mode === 'forward' ? null : $source->id,
            'forward_id' => $mode === 'forward' ? $source->id : null,
            'project_id' => $source->project_id,
        ];
    }

    /**
     * "Re: Frage" stays "Re: Frage"; "AW: Frage" also counts as a reply prefix, "WG:" as a forward.
     */
    public static function subject(string $subject, string $prefix): string
    {
        $pattern = $prefix === 'Re' ? '/^\s*(re|aw|antw)\s*:/i' : '/^\s*(fwd?|wg)\s*:/i';

        return preg_match($pattern, $subject) === 1 ? trim($subject) : trim("{$prefix}: {$subject}");
    }

    public static function replyQuote(Mail $source): string
    {
        $name = $source->direction === 'out' ? 'ich' : ($source->from_name ?: $source->from_email);
        $quoted = implode("\n", array_map(fn (string $line) => rtrim('> '.$line), explode("\n", $source->plainText())));

        return "\n\nAm ".self::date($source->date)." schrieb {$name}:\n{$quoted}\n";
    }

    public static function forwardQuote(Mail $source): string
    {
        $from = $source->from_name ? "{$source->from_name} <{$source->from_email}>" : $source->from_email;
        $to = implode(', ', array_map(fn (array $address) => $address['email'] ?? '', $source->to ?? []));

        return "\n\n---------- Weitergeleitete Nachricht ----------\nVon: {$from}\nDatum: ".self::date($source->date)."\nBetreff: {$source->subject}\nAn: {$to}\n\n".$source->plainText()."\n";
    }

    private static function date(?Carbon $date): string
    {
        return ($date ?? now())->timezone(config('app.timezone'))->locale('de')->isoFormat('dd., D. MMMM YYYY [um] HH:mm');
    }
}
