<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\HasActivity;
use App\Models\Concerns\HasComments;
use App\Models\Concerns\HasLinks;
use App\Models\Concerns\HasTags;
use App\Models\Contracts\Linkable;
use Database\Factories\MailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A mail synced from (or sent through) a mailbox. Like every entity it sits in at most one
 * project (otherwise the inbox); `project_source` says who put it there (mailbox default,
 * rule or manual), and manual assignments are never overridden by rules.
 *
 * @property string $id
 * @property int $user_id
 * @property string $mailbox_id
 * @property string|null $mail_folder_id
 * @property int|null $uid
 * @property string|null $message_id
 * @property string|null $in_reply_to
 * @property array<int, string>|null $references
 * @property string $thread_key
 * @property string $subject
 * @property string $from_name
 * @property string $from_email
 * @property array<int, array{email: string, name: string}>|null $to
 * @property array<int, array{email: string, name: string}>|null $cc
 * @property array<int, array{email: string, name: string}>|null $bcc
 * @property array<int, array{email: string, name: string}>|null $reply_to
 * @property array<int, string>|null $delivered_to
 * @property string|null $send_status queued|sent|failed for mail written in Sietch
 * @property string|null $send_error
 * @property Carbon|null $date
 * @property string $snippet
 * @property string|null $text_body
 * @property string|null $html_body
 * @property bool $has_attachments
 * @property int $size
 * @property bool $is_read
 * @property bool $is_archived
 * @property string $direction in|out
 * @property string|null $project_id
 * @property string|null $project_source mailbox|rule|manual
 */
#[Fillable(['mailbox_id', 'mail_folder_id', 'uid', 'message_id', 'in_reply_to', 'references', 'thread_key', 'subject', 'from_name', 'from_email', 'to', 'cc', 'bcc', 'reply_to', 'delivered_to', 'date', 'snippet', 'text_body', 'html_body', 'has_attachments', 'size', 'is_read', 'is_archived', 'direction', 'send_status', 'send_error', 'project_id', 'project_source'])]
class Mail extends Model implements Linkable
{
    /** @use HasFactory<MailFactory> */
    use BelongsToProject, HasActivity, HasComments, HasFactory, HasLinks, HasTags, HasUlids, SoftDeletes;

    public const TYPE = 'mail';

    protected static function booted(): void
    {
        static::forceDeleted(function (Mail $mail) {
            Storage::disk('local')->deleteDirectory("mail/{$mail->mailbox_id}/{$mail->id}");
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Mailbox, $this>
     */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    /**
     * @return BelongsTo<MailFolder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(MailFolder::class, 'mail_folder_id');
    }

    /**
     * @return HasMany<MailAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(MailAttachment::class);
    }

    /**
     * @param  Builder<Mail>  $query
     */
    public function scopeOwnedBy(Builder $query, User|int $user): void
    {
        $query->where('user_id', $user instanceof User ? $user->id : $user);
    }

    /**
     * Mail waiting in an inbox: incoming and not archived.
     *
     * @param  Builder<Mail>  $query
     */
    public function scopeInInbox(Builder $query): void
    {
        $query->where('direction', 'in')->where('is_archived', false);
    }

    /**
     * Other mails of the same conversation, oldest first.
     *
     * @return Collection<int, Mail>
     */
    public function thread(): Collection
    {
        return self::query()->where('user_id', $this->user_id)->where('thread_key', $this->thread_key)->orderBy('date')->get();
    }

    public function linkType(): string
    {
        return self::TYPE;
    }

    public function linkTitle(): string
    {
        return $this->subject !== '' ? $this->subject : '(kein Betreff)';
    }

    public function linkSubtitle(): ?string
    {
        $sender = $this->direction === 'out' ? 'An '.(($this->to[0]['name'] ?? '') ?: ($this->to[0]['email'] ?? '')) : ($this->from_name ?: $this->from_email);

        return trim($sender.' · '.($this->mailbox?->name ?? ''), ' ·');
    }

    public function linkUrl(): string
    {
        return '/mail?open='.$this->id;
    }

    public function linkIcon(): string
    {
        return 'mail';
    }

    public function linkIsClosed(): bool
    {
        return $this->is_archived;
    }

    /**
     * Root Message-ID of the conversation a message belongs to.
     *
     * @param  array<int, string>  $references
     */
    public static function threadKeyFor(?string $messageId, ?string $inReplyTo, array $references): string
    {
        return $references[0] ?? $inReplyTo ?? $messageId ?? (string) str()->ulid();
    }

    /**
     * The readable text of the mail: the plain part, else the HTML part with its line breaks kept.
     */
    public function plainText(): string
    {
        if ($this->text_body !== null && trim($this->text_body) !== '') {
            return trim($this->text_body);
        }
        $html = (string) preg_replace('/<(style|script|head)\b[^>]*>.*?<\/\1>/is', '', (string) $this->html_body);
        $html = (string) preg_replace('/<br\s*\/?>|<\/(p|div|tr|li|h[1-6])>/i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", (string) preg_replace('/[ \t]+/', ' ', $text)));
    }

    /**
     * Plain-text preview of a body.
     */
    public static function snippetFor(?string $text, ?string $html): string
    {
        $source = $text !== null && trim($text) !== '' ? $text : strip_tags((string) preg_replace('/<(style|script|head)\b[^>]*>.*?<\/\1>/is', '', (string) $html));
        $lines = array_filter(preg_split('/\R/u', html_entity_decode($source, ENT_QUOTES | ENT_HTML5)) ?: [], fn (string $line) => ! str_starts_with(ltrim($line), '>'));

        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', implode(' ', $lines))), 0, 200);
    }

    protected function casts(): array
    {
        return [
            'references' => 'array',
            'to' => 'array',
            'cc' => 'array',
            'bcc' => 'array',
            'reply_to' => 'array',
            'delivered_to' => 'array',
            'date' => 'datetime',
            'has_attachments' => 'boolean',
            'size' => 'integer',
            'uid' => 'integer',
            'is_read' => 'boolean',
            'is_archived' => 'boolean',
        ];
    }
}
