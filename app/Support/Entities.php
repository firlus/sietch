<?php

namespace App\Support;

use App\Models\Contracts\Linkable;
use App\Models\Doc;
use App\Models\Mail;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Registry of all entity types that can be searched, mentioned and linked.
 * New entity types are added to TYPES and implement Linkable (and use HasLinks).
 */
final class Entities
{
    /**
     * @var array<string, class-string<Model&Linkable>>
     */
    public const TYPES = [
        'task' => Task::class,
        'doc' => Doc::class,
        'project' => Project::class,
        'mail' => Mail::class,
    ];

    public static function isType(string $type): bool
    {
        return array_key_exists($type, self::TYPES);
    }

    /**
     * @return (Model&Linkable)|null
     */
    public static function find(User $user, string $type, string $id, bool $withTrashed = false): ?Linkable
    {
        return self::findMany($user, [['type' => $type, 'id' => $id]], $withTrashed)[$type.':'.$id] ?? null;
    }

    /**
     * Load mixed references with one query per type.
     *
     * @param  array<int, array{type: string, id: string}>  $refs
     * @return array<string, Model&Linkable> keyed by "type:id"
     */
    public static function findMany(User $user, array $refs, bool $withTrashed = false): array
    {
        $byType = [];
        foreach ($refs as $ref) {
            if (self::isType($ref['type'])) {
                $byType[$ref['type']][] = $ref['id'];
            }
        }

        $found = [];
        foreach ($byType as $type => $ids) {
            self::query($type, $withTrashed)
                ->where('user_id', $user->id)
                ->whereIn('id', array_values(array_unique($ids)))
                ->get()
                ->each(function (Model $entity) use (&$found, $type) {
                    $found[$type.':'.$entity->getKey()] = $entity;
                });
        }

        return $found;
    }

    /**
     * Search tasks (title), docs (title) and projects (name). Open
     * before closed, recently changed first.
     *
     * @param  array<int, string>  $types
     * @return array<int, Model&Linkable>
     */
    public static function search(User $user, string $query, array $types = [], int $limit = 20): array
    {
        $query = trim($query);
        $types = $types === [] ? array_keys(self::TYPES) : array_values(array_filter($types, self::isType(...)));
        $results = [];

        foreach ($types as $type) {
            $builder = self::query($type)->where('user_id', $user->id);

            match ($type) {
                'task' => $builder->whereLike('title', "%{$query}%"),
                'doc' => $builder->where(fn (Builder $inner) => $inner->whereLike('title', "%{$query}%")->orWhereLike('body', "%{$query}%")),
                'project' => $builder->whereLike('name', "%{$query}%"),
                'mail' => $builder->where(fn (Builder $inner) => $inner->whereLike('subject', "%{$query}%")->orWhereLike('from_name', "%{$query}%")->orWhereLike('from_email', "%{$query}%")->orWhereLike('snippet', "%{$query}%")),
                default => null,
            };

            array_push($results, ...$builder->latest('updated_at')->limit($limit)->get()->all());
        }

        $titleMiss = fn (Linkable $entity) => $query !== '' && mb_stripos($entity->linkTitle(), $query) === false;
        usort($results, fn (Linkable&Model $a, Linkable&Model $b) => [$a->linkIsClosed(), $titleMiss($a), $b->updated_at?->getTimestamp() ?? 0] <=> [$b->linkIsClosed(), $titleMiss($b), $a->updated_at?->getTimestamp() ?? 0]);

        return array_slice($results, 0, $limit);
    }

    /**
     * Search results as the palette and the mention picker show them; doc
     * content hits carry a `snippet` around the first match.
     *
     * @param  array<int, string>  $types
     * @return array<int, array<string, mixed>>
     */
    public static function searchPresented(User $user, string $query, array $types = [], int $limit = 20): array
    {
        return array_map(function (Model&Linkable $entity) use ($query) {
            $presented = self::present($entity);
            if ($entity instanceof Doc && trim($query) !== '' && mb_stripos($entity->title, trim($query)) === false) {
                $presented['snippet'] = self::snippet($entity->body, trim($query));
            }

            return $presented;
        }, self::search($user, $query, $types, $limit));
    }

    /**
     * Plain text around the first match, mention tokens replaced by their alias or removed.
     */
    public static function snippet(string $body, string $query, int $radius = 60): ?string
    {
        $text = preg_replace('/\[\[[a-z_]+:[^\]|]+\|([^\]]+)\]\]/u', '$1', $body) ?? $body;
        $text = preg_replace('/\[\[[^\]]*\]\]/u', '…', $text) ?? $text;
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        $position = mb_stripos($text, $query);
        if ($position === false) {
            return null;
        }
        $start = max(0, $position - $radius);
        $excerpt = mb_substr($text, $start, mb_strlen($query) + 2 * $radius);

        return ($start > 0 ? '…' : '').$excerpt.($start + mb_strlen($excerpt) < mb_strlen($text) ? '…' : '');
    }

    /**
     * @return array{type: string, id: string, title: string, subtitle: string|null, url: string, icon: string, closed: bool, trashed: bool}
     */
    public static function present(Linkable $entity): array
    {
        return [
            'type' => $entity->linkType(),
            'id' => (string) $entity->getKey(),
            'title' => $entity->linkTitle(),
            'subtitle' => $entity->linkSubtitle(),
            'url' => $entity->linkUrl(),
            'icon' => $entity->linkIcon(),
            'closed' => $entity->linkIsClosed(),
            'trashed' => in_array(SoftDeletes::class, class_uses_recursive($entity), true) && $entity->trashed(),
        ];
    }

    /**
     * @return Builder<Model>
     */
    private static function query(string $type, bool $withTrashed = false): Builder
    {
        $class = self::TYPES[$type];

        return $withTrashed ? $class::withTrashed() : $class::query();
    }
}
