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
use App\Support\ProjectPaths;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * @property string $id
 * @property int $user_id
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
 */
#[Fillable([
    'project_id', 'parent_id', 'title', 'description', 'status', 'priority', 'due_date', 'due_time', 'start_date',
    'duration_minutes', 'recurrence_rule', 'recurrence_mode', 'position', 'completed_at', 'canceled_at',
])]
class Task extends Model implements Linkable
{
    /** @use HasFactory<TaskFactory> */
    use BelongsToProject, HasActivity, HasComments, HasFactory, HasLinks, HasTags, HasUlids, SoftDeletes;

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
     * Match a task by its ULID. Tasks have no other short ID.
     *
     * @param  Builder<Task>  $query
     */
    public function scopeWhereReference(Builder $query, string $reference): void
    {
        $query->whereKey(strtolower(trim($reference)));
    }

    /**
     * Resolve a task of the user by ULID or exact title (case-insensitive).
     * Unknown references and ambiguous titles fail with a readable message;
     * ambiguous titles list the candidates with ID and project path.
     *
     * @throws ValidationException
     */
    public static function resolve(User $user, string $reference, bool $withTrashed = false): self
    {
        $reference = trim($reference);
        $query = fn () => self::query()->when($withTrashed, fn (Builder $inner) => $inner->withTrashed())->ownedBy($user);

        $task = $query()->whereReference($reference)->first();
        if ($task !== null) {
            return $task;
        }

        $matches = $reference === '' ? collect() : $query()->whereRaw('lower(title) = ?', [mb_strtolower($reference)])->limit(5)->get();
        if ($matches->count() === 1) {
            return $matches->first();
        }
        if ($matches->count() > 1) {
            $candidates = $matches->map(fn (self $task) => $task->id.' ('.$task->linkSubtitle().')')->implode(', ');

            throw ValidationException::withMessages(['task' => "Mehrere Aufgaben heißen „{$reference}“: {$candidates}. Nutze die ULID."]);
        }

        throw ValidationException::withMessages(['task' => "Keine Aufgabe „{$reference}“ gefunden. Nutze die ULID oder den exakten Titel; tasks_list zeigt IDs."]);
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
        return $this->project_id ? ProjectPaths::path($this->user_id, $this->project_id) : 'Eingang';
    }

    public function linkUrl(): string
    {
        return '/tasks/all?open='.$this->id;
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
