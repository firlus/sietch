<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Sync state of one IMAP folder of a mailbox.
 *
 * @property string $id
 * @property string $mailbox_id
 * @property string $name
 * @property string $role inbox|sent|archive|trash|drafts|junk|other
 * @property int $uid_validity
 * @property int $last_uid
 * @property Carbon|null $synced_at
 */
#[Fillable(['mailbox_id', 'name', 'role', 'uid_validity', 'last_uid', 'synced_at'])]
class MailFolder extends Model
{
    use HasUlids;

    /** Roles that are synced. */
    public const SYNCED_ROLES = ['inbox', 'sent', 'archive'];

    /**
     * @return BelongsTo<Mailbox, $this>
     */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    protected function casts(): array
    {
        return [
            'uid_validity' => 'integer',
            'last_uid' => 'integer',
            'synced_at' => 'datetime',
        ];
    }
}
