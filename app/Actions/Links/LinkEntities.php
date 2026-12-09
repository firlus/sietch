<?php

namespace App\Actions\Links;

use App\Enums\LinkKind;
use App\Models\Contracts\Linkable;
use App\Models\Link;
use App\Support\Actor;
use App\Support\Entities;
use App\Support\LiveUpdates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LinkEntities
{
    /**
     * Link two entities by hand. Idempotent in both directions.
     */
    public function handle(Actor $actor, string $sourceType, string $sourceId, string $targetType, string $targetId): Link
    {
        $source = Entities::find($actor->user, $sourceType, $sourceId);
        $target = Entities::find($actor->user, $targetType, $targetId);

        if ($source === null) {
            throw ValidationException::withMessages(['source_id' => 'Die Ausgangs-Entität wurde nicht gefunden.']);
        }
        if ($target === null) {
            throw ValidationException::withMessages(['target_id' => 'Die Ziel-Entität wurde nicht gefunden.']);
        }
        if ($sourceType === $targetType && $source->getKey() === $target->getKey()) {
            throw ValidationException::withMessages(['target_id' => 'Eine Entität kann nicht mit sich selbst verknüpft werden.']);
        }

        $existing = self::relatedBetween($source, $target);
        if ($existing !== null) {
            return $existing;
        }

        $link = DB::transaction(function () use ($actor, $source, $target) {
            $link = Link::query()->create([
                'user_id' => $actor->user->id,
                'source_type' => $source->getMorphClass(),
                'source_id' => $source->getKey(),
                'target_type' => $target->getMorphClass(),
                'target_id' => $target->getKey(),
                'kind' => LinkKind::Related,
            ]);
            self::record($actor, $source, $target, 'linked');
            self::record($actor, $target, $source, 'linked');

            return $link;
        });

        self::publish($actor, $source, 'linked');
        self::publish($actor, $target, 'linked');

        return $link;
    }

    private static function relatedBetween(Model $a, Model $b): ?Link
    {
        $pair = fn ($query, Model $from, Model $to) => $query
            ->where('source_type', $from->getMorphClass())->where('source_id', $from->getKey())
            ->where('target_type', $to->getMorphClass())->where('target_id', $to->getKey());

        return Link::query()
            ->where('kind', LinkKind::Related)
            ->where(fn ($query) => $query
                ->where(fn ($inner) => $pair($inner, $a, $b))
                ->orWhere(fn ($inner) => $pair($inner, $b, $a)))
            ->first();
    }

    /**
     * Record a link change in the history of $subject, if it keeps one.
     */
    public static function record(Actor $actor, Model&Linkable $subject, Model&Linkable $other, string $event): void
    {
        if (method_exists($subject, 'recordActivity')) {
            $subject->recordActivity($actor, $event, ['target' => ['from' => null, 'to' => ['type' => $other->linkType(), 'title' => $other->linkTitle()]]]);
        }
    }

    public static function publish(Actor $actor, Model&Linkable $entity, string $action): void
    {
        $projectId = $entity->linkType() === 'project' ? (string) $entity->getKey() : $entity->getAttribute('project_id');
        LiveUpdates::publish($actor->user->id, $entity->linkType(), (string) $entity->getKey(), $action, [$projectId]);
    }
}
