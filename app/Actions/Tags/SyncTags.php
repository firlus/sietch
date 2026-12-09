<?php

namespace App\Actions\Tags;

use App\Models\Tag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Tag assignment for every taggable entity (tasks, docs …). Project tags are
 * only allowed inside their project's subtree; global tags everywhere.
 */
class SyncTags
{
    /**
     * Replace the entity's tags.
     *
     * @param  Model&object{user_id: int, project_id: string|null}  $entity  a model using HasTags
     * @param  array<int, string>  $tagIds
     * @return array{attached: array<int, string>, detached: array<int, string>}
     */
    public function handle(Model $entity, array $tagIds): array
    {
        $tagIds = array_values(array_unique($tagIds));
        $usable = Tag::query()->ownedBy($entity->user_id)->usableIn($entity->project_id)->whereIn('id', $tagIds)->pluck('id')->all();

        if (array_diff($tagIds, $usable) !== []) {
            throw ValidationException::withMessages(['tag_ids' => 'Mindestens ein Label gehört zu einem anderen Projekt und passt hier nicht.']);
        }

        $result = $entity->tags()->sync($usable);

        return ['attached' => $result['attached'], 'detached' => $result['detached']];
    }

    /**
     * Drop project tags that no longer fit after the entity moved to another project.
     *
     * @return array<int, string> IDs of removed tags
     */
    public function dropUnusable(Model $entity): array
    {
        $usable = Tag::query()->ownedBy($entity->user_id)->usableIn($entity->project_id)->pluck('id')->all();
        $current = $entity->tags()->pluck('tags.id')->all();
        $remove = array_values(array_diff($current, $usable));

        if ($remove !== []) {
            $entity->tags()->detach($remove);
        }

        return $remove;
    }
}
