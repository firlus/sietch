<?php

namespace App\Mcp\Tools;

use App\Models\Project;

/**
 * Readable project paths ("Arbeit / Sietch / Release") for agent output.
 */
final class ProjectPaths
{
    /**
     * @return array<string, string> project ID => path
     */
    public static function for(int $userId): array
    {
        $projects = Project::query()->where('user_id', $userId)->get(['id', 'parent_id', 'name'])->keyBy('id');
        $paths = [];

        foreach ($projects as $id => $project) {
            $names = [];
            $cursor = $project;
            $guard = 0;
            while ($cursor !== null && $guard++ < 64) {
                array_unshift($names, $cursor->name);
                $cursor = $cursor->parent_id ? $projects->get($cursor->parent_id) : null;
            }
            $paths[$id] = implode(' / ', $names);
        }

        return $paths;
    }
}
