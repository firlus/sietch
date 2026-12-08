<?php

namespace App\Models;

use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * A label for filtering. Global when `project_id` is null; otherwise usable
 * on entities inside that project's subtree.
 *
 * @property string $id
 * @property int $user_id
 * @property string|null $project_id
 * @property string $name
 * @property string $color
 */
#[Fillable(['project_id', 'name', 'color'])]
class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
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
     * @return MorphToMany<Task, $this>
     */
    public function tasks(): MorphToMany
    {
        return $this->morphedByMany(Task::class, 'taggable');
    }

    /**
     * @param  Builder<Tag>  $query
     */
    public function scopeOwnedBy(Builder $query, User|int $user): void
    {
        $query->where('user_id', $user instanceof User ? $user->id : $user);
    }

    /**
     * Tags usable on an entity in the given project: global tags plus tags of
     * that project and its ancestors.
     *
     * @param  Builder<Tag>  $query
     */
    public function scopeUsableIn(Builder $query, ?string $projectId): void
    {
        $lineage = Project::lineageIdsFor($projectId);

        $query->where(fn (Builder $inner) => $inner->whereNull('project_id')->orWhereIn('project_id', $lineage));
    }

    public function isGlobal(): bool
    {
        return $this->project_id === null;
    }
}
