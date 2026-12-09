<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\HasActivity;
use App\Models\Concerns\HasComments;
use App\Models\Concerns\HasLinks;
use App\Models\Concerns\HasTags;
use App\Models\Contracts\Linkable;
use App\Support\ProjectPaths;
use Database\Factories\DocFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A markdown document. Like a task it sits in at most one project (otherwise
 * in the inbox) and counts towards every ancestor project. Invariant
 * (enforced by the doc actions): a doc in a folder has the folder's project.
 *
 * @property string $id
 * @property int $user_id
 * @property string|null $project_id
 * @property string|null $folder_id
 * @property string $title
 * @property string $body
 * @property float $position
 */
#[Fillable(['project_id', 'folder_id', 'title', 'body', 'position'])]
class Doc extends Model implements Linkable
{
    /** @use HasFactory<DocFactory> */
    use BelongsToProject, HasActivity, HasComments, HasFactory, HasLinks, HasTags, HasUlids, SoftDeletes;

    public const TYPE = 'doc';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'body' => '',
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
    public function folder(): BelongsTo
    {
        return $this->belongsTo(DocFolder::class, 'folder_id');
    }

    /**
     * @param  Builder<Doc>  $query
     */
    public function scopeOwnedBy(Builder $query, User|int $user): void
    {
        $query->where('user_id', $user instanceof User ? $user->id : $user);
    }

    public function linkType(): string
    {
        return self::TYPE;
    }

    public function linkTitle(): string
    {
        return $this->title;
    }

    public function linkSubtitle(): ?string
    {
        return ProjectPaths::path($this->user_id, $this->project_id);
    }

    public function linkUrl(): string
    {
        return '/docs/'.$this->id;
    }

    public function linkIcon(): string
    {
        return 'notebook';
    }

    public function linkIsClosed(): bool
    {
        return false;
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
