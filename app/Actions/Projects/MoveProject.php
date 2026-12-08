<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MoveProject
{
    /**
     * Move a project under a new parent (null = top level) and/or to a new
     * position among its siblings. Everything inside the project moves along.
     */
    public function handle(Actor $actor, Project $project, ?string $parentId, ?float $position = null): Project
    {
        $previousParentId = $project->parent_id;

        if ($parentId !== null) {
            $parent = Project::query()->ownedBy($actor->user)->find($parentId);

            if ($parent === null) {
                throw ValidationException::withMessages(['parent_id' => 'Das Zielprojekt gibt es nicht.']);
            }
            if ($project->containsProject($parentId)) {
                throw ValidationException::withMessages(['parent_id' => 'Ein Projekt kann nicht in sich selbst oder eines seiner Unterprojekte verschoben werden.']);
            }
        }

        DB::transaction(function () use ($project, $parentId, $position, $previousParentId) {
            if ($parentId !== $previousParentId) {
                $this->relinkSubtree($project, $parentId);
                $project->parent_id = $parentId;
            }

            $project->position = $position ?? ((float) Project::query()->where('user_id', $project->user_id)->where('parent_id', $parentId)->max('position') + 1);
            $project->save();
        });

        LiveUpdates::publish($actor->user->id, 'project', $project->id, 'moved', [$project->id, $previousParentId]);

        return $project;
    }

    /**
     * Rewrite the closure table: detach the subtree from its old ancestors and
     * attach it below every ancestor of the new parent.
     */
    private function relinkSubtree(Project $project, ?string $parentId): void
    {
        $subtree = DB::table('project_paths')->select('descendant_id')->where('ancestor_id', $project->id);

        DB::table('project_paths')
            ->whereIn('descendant_id', $subtree)
            ->whereNotIn('ancestor_id', DB::table('project_paths')->select('descendant_id')->where('ancestor_id', $project->id))
            ->delete();

        if ($parentId === null) {
            return;
        }

        DB::table('project_paths')->insertUsing(
            ['ancestor_id', 'descendant_id', 'depth'],
            DB::table('project_paths as supertree')
                ->crossJoin('project_paths as subtree')
                ->select('supertree.ancestor_id', 'subtree.descendant_id', DB::raw('supertree.depth + subtree.depth + 1'))
                ->where('supertree.descendant_id', $parentId)
                ->where('subtree.ancestor_id', $project->id),
        );
    }
}
