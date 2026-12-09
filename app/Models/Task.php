<?php

namespace App\Models;

use App\Enums\RecurrenceMode;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\HasActivity;
use App\Models\Concerns\HasComments;
use App\Models\Concerns\HasLinks;
use App\Models\Concerns\HasTags;
use App\Models\Contracts\Linkable;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property int $number
 * @property string|null $parent_id
 * @property string $title
 * @property string|null $description
 * @property TaskStatus $status
 * @property TaskPriority $priority
 * @property Carbon|null $due_date
 * @property string|null $due_time
 * @property Carbon|null $start_date
 * @property int|null $duration_minutes
 * @property string|null $recurrence_rule
 * @property RecurrenceMode $recurrence_mode
 * @property float $position
 * @property Carbon|null $completed_at
 * @property Carbon|null $canceled_at
 * @property-read string $key
 */
#[Fillable([
    'project_id', 'parent_id', 'title', 'description', 'status', 'priority', 'due_date', 'due_time', 'start_date',
    'duration_minutes', 'recurrence_rule', 'recurrence_mode', 'position', 'completed_at', 'canceled_at',
])]
class Task extends Model implements Linkable
{
    /** @use HasFactory<TaskFactory> */
    use BelongsToProject, HasActivity, HasComments, HasFactory, HasLinks, HasTags, HasUlids, SoftDeletes;

    public const KEY_PREFIX = 'TSK';

    /**
     * Mirrors the column defaults, so new models are complete before a refresh.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'todo',
        'priority' => 'none',
        'recurrence_mode' => 'fixed',
        'position' => 0,
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'parent_id');
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function subtasks(): HasMany
    {
        return $this->hasMany(Task::class, 'parent_id');
    }

    /**
     * @param  Builder<Task>  $query
     */
    public function scopeOwnedBy(Builder $query, User|int $user): void
    {
        $query->where('user_id', $user instanceof User ? $user->id : $user);
    }

    /**
     * @param  Builder<Task>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', TaskStatus::openValues());
    }

    /**
     * Resolve a task by ULID, "TSK-142", "#142" or "142".
     *
     * @param  Builder<Task>  $query
     */
    public function scopeWhereReference(Builder $query, string $reference): void
    {
        $reference = trim($reference);

        if (preg_match('/^(?:'.self::KEY_PREFIX.'-|#)?(\d+)$/i', $reference, $matches)) {
            $query->where('number', (int) $matches[1]);

            return;
        }

        $query->whereKey($reference);
    }

    /**
     * The short readable ID, e.g. "TSK-142".
     *
     * @return Attribute<string, never>
     */
    protected function key(): Attribute
    {
        return Attribute::get(fn () => self::KEY_PREFIX.'-'.$this->number);
    }

    public function isRecurring(): bool
    {
        return $this->recurrence_rule !== null && $this->recurrence_rule !== '';
    }

    public function linkType(): string
    {
        return 'task';
    }

    public function linkTitle(): string
    {
        return $this->title;
    }

    public function linkSubtitle(): ?string
    {
        return $this->key;
    }

    public function linkUrl(): string
    {
        return '/tasks/all?open='.$this->key;
    }

    public function linkIcon(): string
    {
        return 'circle-check';
    }

    public function linkIsClosed(): bool
    {
        return $this->status->isClosed();
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'recurrence_mode' => RecurrenceMode::class,
            'due_date' => 'date:Y-m-d',
            'start_date' => 'date:Y-m-d',
            'duration_minutes' => 'integer',
            'position' => 'float',
            'completed_at' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }
}
