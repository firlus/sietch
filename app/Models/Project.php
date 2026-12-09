<?php

namespace App\Models;

use App\Models\Concerns\HasLinks;
use App\Models\Contracts\Linkable;
use App\Support\ProjectPaths;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A container for entities of every type. Projects nest without limit; an
 * entity in a project also belongs to every ancestor of that project. The
 * hierarchy is mirrored in the `project_paths` closure table.
 *
 * @property string $id
 * @property int $user_id
 * @property string|null $parent_id
 * @property string $name
 * @property string|null $emoji
 * @property string $color
 * @property float $position
 * @property bool $include_subproject_docs
 * @property Carbon|null $archived_at
 */
#[Fillable(['parent_id', 'name', 'emoji', 'color', 'include_subproject_docs', 'position', 'archived_at'])]
class Project extends Model implements Linkable
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, HasLinks, HasUlids, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'color' => 'gray',
        'include_subproject_docs' => false,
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
     * @return BelongsTo<Project, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'parent_id');
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Project::class, 'parent_id');
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * @return HasMany<Doc, $this>
     */
    public function docs(): HasMany
    {
        return $this->hasMany(Doc::class);
    }

    /**
     * @return HasMany<DocFolder, $this>
     */
    public function docFolders(): HasMany
    {
        return $this->hasMany(DocFolder::class);
    }

    /**
     * @return HasMany<Tag, $this>
     */
    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class);
    }

    /**
     * @param  Builder<Project>  $query
     */
    public function scopeOwnedBy(Builder $query, User|int $user): void
    {
        $query->where('user_id', $user instanceof User ? $user->id : $user);
    }

    /**
     * @param  Builder<Project>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * IDs of this project and all its descendants.
     *
     * @return array<int, string>
     */
    public function subtreeIds(): array
    {
        return DB::table('project_paths')->where('ancestor_id', $this->id)->pluck('descendant_id')->all();
    }

    /**
     * IDs of this project and all its ancestors, nearest first.
     *
     * @return array<int, string>
     */
    public function lineageIds(): array
    {
        return static::lineageIdsFor($this->id);
    }

    /**
     * @return array<int, string>
     */
    public static function lineageIdsFor(?string $projectId): array
    {
        if ($projectId === null) {
            return [];
        }

        return DB::table('project_paths')->where('descendant_id', $projectId)->orderBy('depth')->pluck('ancestor_id')->all();
    }

    /**
     * Ancestors from the root down to the direct parent, for breadcrumbs.
     *
     * @return Collection<int, Project>
     */
    public function ancestors(): Collection
    {
        $ids = array_reverse(array_slice($this->lineageIds(), 1));

        return static::query()->whereIn('id', $ids)->get()->sortBy(fn (Project $project) => array_search($project->id, $ids, true))->values();
    }

    /**
     * Whether `$candidate` is this project or lies inside its subtree.
     */
    public function containsProject(string $candidateId): bool
    {
        return DB::table('project_paths')->where('ancestor_id', $this->id)->where('descendant_id', $candidateId)->exists();
    }

    public function linkType(): string
    {
        return 'project';
    }

    public function linkTitle(): string
    {
        return $this->name;
    }

    public function linkSubtitle(): ?string
    {
        return ProjectPaths::path($this->user_id, $this->parent_id);
    }

    public function linkUrl(): string
    {
        return '/projects/'.$this->id;
    }

    public function linkIcon(): string
    {
        return 'folder-kanban';
    }

    public function linkIsClosed(): bool
    {
        return $this->archived_at !== null;
    }

    protected static function booted(): void
    {
        static::saved(fn () => ProjectPaths::flush());
        static::deleted(fn () => ProjectPaths::flush());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'float',
            'include_subproject_docs' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }
}
