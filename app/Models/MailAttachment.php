<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An attachment of a mail, stored on the local disk. Oversized ones keep only metadata (path null).
 *
 * @property string $id
 * @property string $mail_id
 * @property string $filename
 * @property string $mime_type
 * @property int $size
 * @property string|null $content_id
 * @property bool $inline
 * @property string|null $path
 */
#[Fillable(['filename', 'mime_type', 'size', 'content_id', 'inline', 'path'])]
class MailAttachment extends Model
{
    use HasUlids;

    /** Larger attachments are not stored. */
    public const MAX_BYTES = 25 * 1024 * 1024;

    /**
     * @return BelongsTo<Mail, $this>
     */
    public function mail(): BelongsTo
    {
        return $this->belongsTo(Mail::class);
    }

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'inline' => 'boolean',
        ];
    }
}
