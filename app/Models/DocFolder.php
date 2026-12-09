<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProject;
use Database\Factories\DocFolderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A folder for docs, nested without limit. Invariant (enforced by the doc
 * actions): a subfolder and every doc inside always have the folder's project.
 *
 * @property string $id
 * @property int $user_id
 * @property string|null $project_id
 * @property string|null $parent_id
 * @property string $name
 * @property float $position
 */
#[Fillable(['project_id', 'parent_id', 'name', 'position'])]
class DocFolder extends Model
{
    /** @use HasFactory<DocFolderFactory> */
    use BelongsToProject, HasFactory, HasUlids, SoftDeletes;

    public const TYPE = 'doc_folder';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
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
     * @return BelongsTo<DocFolder, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(DocFolder::class, 'parent_id');
    }

    /**
     * @return HasMany<DocFolder, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(DocFolder::class, 'parent_id');
    }

    /**
     * @return HasMany<Doc, $this>
     */
    public function docs(): HasMany
    {
        return $this->hasMany(Doc::class, 'folder_id');
    }

    /**
     * @param  Builder<DocFolder>  $query
     */
    public function scopeOwnedBy(Builder $query, User|int $user): void
    {
        $query->where('user_id', $user instanceof User ? $user->id : $user);
    }

    /**
     * IDs of this folder and all nested folders.
     *
     * @return array<int, string>
     */
    public function subtreeIds(bool $withTrashed = false): array
    {
        $ids = [$this->id];
        $frontier = [$this->id];

        while ($frontier !== []) {
            $frontier = static::query()
                ->when($withTrashed, fn (Builder $query) => $query->withTrashed())
                ->whereIn('parent_id', $frontier)
                ->pluck('id')
                ->all();
            $ids = [...$ids, ...$frontier];
        }

        return $ids;
    }

    /**
     * Folder names from the root down to this folder, for breadcrumbs.
     *
     * @return array<int, string>
     */
    public function pathNames(): array
    {
        $names = [];
        $cursor = $this;
        $guard = 0;

        while ($cursor !== null && $guard++ < 64) {
            array_unshift($names, $cursor->name);
            $cursor = $cursor->parent_id ? static::withTrashed()->find($cursor->parent_id) : null;
        }

        return $names;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'float',
        ];
    }
}
