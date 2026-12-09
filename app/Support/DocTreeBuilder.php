<?php

namespace App\Support;

use App\Http\Resources\DocFolderResource;
use App\Http\Resources\DocResource;
use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Project;
use App\Models\User;

/**
 * The docs tree of a project. Every non-archived subproject appears as a
 * project folder, nested as deep as the project tree, holding its own folders
 * and docs. Built with a fixed number of queries.
 */
final class DocTreeBuilder
{
    /**
     * @return array{folders: array<int, mixed>, docs: array<int, mixed>, projects: array<int, array<string, mixed>>}
     */
    public static function for(User $user, Project $project): array
    {
        $subtree = Project::query()
            ->ownedBy($user)
            ->whereIn('id', $project->subtreeIds())
            ->where(fn ($query) => $query->whereNull('archived_at')->orWhere('id', $project->id))
            ->orderBy('position')
            ->get(['id', 'parent_id', 'name', 'emoji', 'color', 'position']);

        $included = [$project->id];
        $virtual = [];
        $queue = [$project->id];
        while ($queue !== []) {
            $current = $subtree->firstWhere('id', array_shift($queue));
            if ($current === null) {
                continue;
            }
            foreach ($subtree->where('parent_id', $current->id) as $child) {
                $included[] = $child->id;
                $queue[] = $child->id;
                $virtual[] = [
                    'id' => 'project:'.$child->id,
                    'project_id' => $child->id,
                    'parent_project_id' => $current->id,
                    'name' => $child->name,
                    'emoji' => $child->emoji,
                    'color' => $child->color,
                    'position' => $child->position,
                ];
            }
        }

        $folders = DocFolder::query()->ownedBy($user)->whereIn('project_id', $included)->orderBy('position')->get();
        $docs = Doc::query()->ownedBy($user)->whereIn('project_id', $included)->with('tags:id')->orderBy('position')->get();

        return [
            'folders' => DocFolderResource::collection($folders)->resolve(),
            'docs' => DocResource::collection($docs)->resolve(),
            'projects' => $virtual,
        ];
    }
}
