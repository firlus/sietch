<?php

namespace App\Actions\Links;

use App\Enums\LinkKind;
use App\Models\Contracts\Linkable;
use App\Models\Link;
use App\Support\Actor;
use App\Support\Entities;
use App\Support\LiveUpdates;
use App\Support\Mentions;
use Illuminate\Database\Eloquent\Model;

class SyncMentions
{
    /**
     * Align the mention links of one text field ($origin) with its tokens.
     *
     * @return array<int, array{type: string, id: string, action: string}> changed targets
     */
    public function handle(Actor $actor, Model&Linkable $source, string $origin, ?string $text): array
    {
        $sourceType = $source->getMorphClass();
        $sourceId = (string) $source->getKey();

        $wanted = [];
        $refs = array_filter(Mentions::parse($text), fn (array $ref) => ! ($ref['type'] === $sourceType && $ref['id'] === $sourceId));
        foreach (Entities::findMany($actor->user, array_values($refs), withTrashed: true) as $key => $entity) {
            $wanted[$key] = $entity;
        }

        $existing = Link::query()
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->where('kind', LinkKind::Mention)
            ->where('origin', $origin)
            ->get()
            ->keyBy(fn (Link $link) => $link->target_type.':'.$link->target_id);

        $changes = [];
        foreach ($existing as $key => $link) {
            if (! isset($wanted[$key])) {
                $link->delete();
                $changes[] = ['type' => $link->target_type, 'id' => $link->target_id, 'action' => 'unlinked'];
            }
        }
        foreach ($wanted as $key => $entity) {
            if (! $existing->has($key)) {
                Link::query()->create([
                    'user_id' => $actor->user->id,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'target_type' => $entity->getMorphClass(),
                    'target_id' => $entity->getKey(),
                    'kind' => LinkKind::Mention,
                    'origin' => $origin,
                ]);
                $changes[] = ['type' => $entity->getMorphClass(), 'id' => (string) $entity->getKey(), 'action' => 'linked'];
            }
        }

        $entities = $changes === [] ? [] : Entities::findMany($actor->user, $changes, withTrashed: true);
        foreach ($changes as $change) {
            $target = $entities[$change['type'].':'.$change['id']] ?? null;
            $projectId = $target?->getAttribute($change['type'] === 'project' ? 'id' : 'project_id');
            LiveUpdates::publish($actor->user->id, $change['type'], $change['id'], $change['action'], [$projectId]);
        }

        return $changes;
    }

    /**
     * Remove all mention links of a text field that no longer exists (e.g. a deleted comment).
     */
    public function forget(Model&Linkable $source, string $origin): void
    {
        Link::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->where('kind', LinkKind::Mention)
            ->where('origin', $origin)
            ->delete();
    }
}
