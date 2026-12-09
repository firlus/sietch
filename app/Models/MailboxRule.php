<?php

namespace App\Models;

use Database\Factories\MailboxRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Mail from/to this address (or *@domain) belongs to this project." Rules of a mailbox are
 * ordered by position; the first match wins.
 *
 * @property string $id
 * @property string $mailbox_id
 * @property string $field from|to
 * @property string $pattern lowercased address or *@domain
 * @property string $project_id
 * @property float $position
 */
#[Fillable(['field', 'pattern', 'project_id', 'position'])]
class MailboxRule extends Model
{
    /** @use HasFactory<MailboxRuleFactory> */
    use HasFactory, HasUlids;

    /** An address or a domain wildcard. */
    public const PATTERN = '/^(\*|[^\s@*]+)@[^\s@*]+\.[^\s@*]+$/';

    /**
     * @return BelongsTo<Mailbox, $this>
     */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Whether one of the addresses matches the pattern (case-insensitive).
     *
     * @param  array<int, string>  $addresses
     */
    public function matchesAny(array $addresses): bool
    {
        foreach ($addresses as $address) {
            $address = strtolower(trim($address));
            if ($address === '') {
                continue;
            }
            if (str_starts_with($this->pattern, '*@') ? str_ends_with($address, substr($this->pattern, 1)) : $address === $this->pattern) {
                return true;
            }
        }

        return false;
    }

    protected function casts(): array
    {
        return ['position' => 'float'];
    }
}
