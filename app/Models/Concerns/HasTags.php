<?php

namespace App\Models\Concerns;

use App\Models\Tag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

trait HasTags
{
    /**
     * @return MorphToMany<Tag, $this>
     */
    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    /**
     * Entities carrying all of the given tags.
     *
     * @param  Builder<static>  $query
     * @param  array<int, string>  $tagIds
     */
    public function scopeWithAllTags(Builder $query, array $tagIds): void
    {
        foreach ($tagIds as $tagId) {
            $query->whereHas('tags', fn (Builder $tags) => $tags->whereKey($tagId));
        }
    }
}
