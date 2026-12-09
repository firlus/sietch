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

    /**
     * The whole hierarchy for the docs area: every non-archived project as a
     * project folder (roots have no parent_project_id), with all folders and
     * docs that belong to a project. Children of archived projects are hidden
     * with them. Docs without a project live in the inbox, not here.
     *
     * @return array{folders: array<int, mixed>, docs: array<int, mixed>, projects: array<int, array<string, mixed>>}
     */
    public static function forAll(User $user): array
    {
        $projects = Project::query()->ownedBy($user)->orderBy('position')->get(['id', 'parent_id', 'name', 'emoji', 'color', 'position', 'archived_at']);

        $visible = [];
        $queue = [null];
        while ($queue !== []) {
            $parentId = array_shift($queue);
            foreach ($projects->where('parent_id', $parentId)->whereNull('archived_at') as $project) {
                $visible[] = $project;
                $queue[] = $project->id;
            }
        }
        $ids = array_map(fn (Project $project) => $project->id, $visible);

        $folders = DocFolder::query()->ownedBy($user)->whereIn('project_id', $ids)->orderBy('position')->get();
        $docs = Doc::query()->ownedBy($user)->whereIn('project_id', $ids)->with('tags:id')->orderBy('position')->get();

        return [
            'folders' => DocFolderResource::collection($folders)->resolve(),
            'docs' => DocResource::collection($docs)->resolve(),
            'projects' => array_map(fn (Project $project) => [
                'id' => 'project:'.$project->id,
                'project_id' => $project->id,
                'parent_project_id' => $project->parent_id,
                'name' => $project->name,
                'emoji' => $project->emoji,
                'color' => $project->color,
                'position' => $project->position,
            ], $visible),
        ];
    }

    /**
     * Folders and docs without a project.
     *
     * @return array{folders: array<int, mixed>, docs: array<int, mixed>, projects: array<int, array<string, mixed>>}
     */
    public static function inbox(User $user): array
    {
        $folders = DocFolder::query()->ownedBy($user)->whereNull('project_id')->orderBy('position')->get();
        $docs = Doc::query()->ownedBy($user)->whereNull('project_id')->with('tags:id')->orderBy('position')->get();

        return [
            'folders' => DocFolderResource::collection($folders)->resolve(),
            'docs' => DocResource::collection($docs)->resolve(),
            'projects' => [],
        ];
    }
}
