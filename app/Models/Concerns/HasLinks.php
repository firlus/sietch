<?php

namespace App\Models\Concerns;

use App\Enums\LinkKind;
use App\Models\Link;
use App\Models\User;
use App\Support\Entities;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Links in both directions for a Linkable model.
 */
trait HasLinks
{
    public static function bootHasLinks(): void
    {
        static::forceDeleted(function (self $entity) {
            Link::query()
                ->where(fn ($query) => $query->where('source_type', $entity->getMorphClass())->where('source_id', $entity->getKey()))
                ->orWhere(fn ($query) => $query->where('target_type', $entity->getMorphClass())->where('target_id', $entity->getKey()))
                ->delete();
        });
    }

    /**
     * @return MorphMany<Link, $this>
     */
    public function outgoingLinks(): MorphMany
    {
        return $this->morphMany(Link::class, 'source');
    }

    /**
     * @return MorphMany<Link, $this>
     */
    public function incomingLinks(): MorphMany
    {
        return $this->morphMany(Link::class, 'target');
    }

    /**
     * Every entity connected to this one, one entry per counterpart however
     * often it is linked or mentioned.
     *
     * @return array<int, array<string, mixed>>
     */
    public function linkedEntities(User $user): array
    {
        $type = $this->getMorphClass();
        $id = (string) $this->getKey();

        $links = Link::query()
            ->where('user_id', $user->id)
            ->where(fn ($query) => $query
                ->where(fn ($inner) => $inner->where('source_type', $type)->where('source_id', $id))
                ->orWhere(fn ($inner) => $inner->where('target_type', $type)->where('target_id', $id)))
            ->oldest()
            ->get();

        $grouped = [];
        foreach ($links as $link) {
            $other = $link->counterpart($type, $id);
            $key = $other['type'].':'.$other['id'];
            if ($key === $type.':'.$id) {
                continue;
            }
            $grouped[$key] ??= ['ref' => $other, 'kinds' => [], 'link_ids' => []];
            $grouped[$key]['kinds'][$link->kind->value] = true;
            if ($link->kind !== LinkKind::Mention) {
                $grouped[$key]['link_ids'][] = $link->id;
            }
        }

        $entities = Entities::findMany($user, array_column($grouped, 'ref'), withTrashed: true);

        $result = [];
        foreach ($grouped as $key => $entry) {
            if (! isset($entities[$key])) {
                continue;
            }
            $result[] = [
                ...Entities::present($entities[$key]),
                'kinds' => array_keys($entry['kinds']),
                'link_ids' => $entry['link_ids'],
            ];
        }

        return $result;
    }
}
