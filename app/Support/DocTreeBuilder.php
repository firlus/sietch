<?php

namespace App\Support;

use App\Http\Resources\DocFolderResource;
use App\Http\Resources\DocResource;
use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Project;
use App\Models\User;

/**
 * The docs tree of a project. With "include_subproject_docs", each direct
 * subproject appears as a project folder holding what that subproject's own
 * docs view shows (its own setting decides about grandchildren). Built with
 * a fixed number of queries.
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
            ->get(['id', 'parent_id', 'name', 'emoji', 'color', 'position', 'include_subproject_docs']);

        $included = [$project->id];
        $virtual = [];
        $queue = [$project->id];
        while ($queue !== []) {
            $current = $subtree->firstWhere('id', array_shift($queue));
            if ($current === null || ! $current->include_subproject_docs) {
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
