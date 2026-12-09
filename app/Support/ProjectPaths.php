<?php

namespace App\Support;

use App\Models\Project;

/**
 * Readable project paths ("Finanzen / Steuer 2026") for subtitles. Loads all
 * projects of a user once per request; Project model events flush the cache.
 */
final class ProjectPaths
{
    /**
     * @var array<int, array<string, array{name: string, parent_id: string|null}>>
     */
    private static array $cache = [];

    public static function path(int $userId, ?string $projectId): ?string
    {
        if ($projectId === null) {
            return null;
        }

        $projects = self::$cache[$userId] ??= Project::withTrashed()
            ->where('user_id', $userId)
            ->get(['id', 'name', 'parent_id'])
            ->mapWithKeys(fn (Project $project) => [$project->id => ['name' => $project->name, 'parent_id' => $project->parent_id]])
            ->all();

        $names = [];
        $cursor = $projectId;
        $guard = 0;
        while ($cursor !== null && isset($projects[$cursor]) && $guard++ < 64) {
            array_unshift($names, $projects[$cursor]['name']);
            $cursor = $projects[$cursor]['parent_id'];
        }

        return $names === [] ? null : implode(' / ', $names);
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
