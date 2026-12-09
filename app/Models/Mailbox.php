<?php

namespace App\Models;

use App\Mail\Client\MailServerSettings;
use Database\Factories\MailboxFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An IMAP/SMTP account with a display name and an optional default project for its mail.
 * Passwords are encrypted with APP_KEY and never leave the server.
 *
 * @property string $id
 * @property int $user_id
 * @property string $name
 * @property string $email
 * @property string|null $from_name
 * @property string $imap_host
 * @property int $imap_port
 * @property string $imap_encryption
 * @property string $imap_username
 * @property string $imap_password
 * @property string $smtp_host
 * @property int $smtp_port
 * @property string $smtp_encryption
 * @property string|null $smtp_username
 * @property string|null $smtp_password
 * @property string|null $project_id
 * @property float $position
 * @property bool $sync_enabled
 * @property Carbon|null $last_synced_at
 * @property string|null $last_error
 */
#[Fillable(['name', 'email', 'from_name', 'imap_host', 'imap_port', 'imap_encryption', 'imap_username', 'imap_password', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username', 'smtp_password', 'project_id', 'position', 'sync_enabled'])]
#[Hidden(['imap_password', 'smtp_password'])]
class Mailbox extends Model
{
    /** @use HasFactory<MailboxFactory> */
    use HasFactory, HasUlids;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return HasMany<Mail, $this>
     */
    public function mails(): HasMany
    {
        return $this->hasMany(Mail::class);
    }

    /**
     * @return HasMany<MailboxRule, $this>
     */
    public function rules(): HasMany
    {
        return $this->hasMany(MailboxRule::class)->orderBy('position');
    }

    /**
     * @return HasMany<MailFolder, $this>
     */
    public function folders(): HasMany
    {
        return $this->hasMany(MailFolder::class);
    }

    /**
     * @param  Builder<Mailbox>  $query
     */
    public function scopeOwnedBy(Builder $query, User|int $user): void
    {
        $query->where('user_id', $user instanceof User ? $user->id : $user);
    }

    public function imapSettings(): MailServerSettings
    {
        return new MailServerSettings($this->imap_host, $this->imap_port, $this->imap_encryption, $this->imap_username, $this->imap_password);
    }

    /**
     * SMTP login falls back to the IMAP credentials.
     */
    public function smtpSettings(): MailServerSettings
    {
        return new MailServerSettings(
            $this->smtp_host,
            $this->smtp_port,
            $this->smtp_encryption,
            $this->smtp_username ?: $this->imap_username,
            $this->smtp_password ?: $this->imap_password,
        );
    }

    protected function casts(): array
    {
        return [
            'imap_port' => 'integer',
            'smtp_port' => 'integer',
            'imap_password' => 'encrypted',
            'smtp_password' => 'encrypted',
            'position' => 'float',
            'sync_enabled' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }
}
