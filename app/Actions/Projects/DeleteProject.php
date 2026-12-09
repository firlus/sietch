<?php

namespace App\Actions\Projects;

use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\DB;

class DeleteProject
{
    /**
     * Keep the contents: subprojects, tasks and project tags move up to the
     * deleted project's parent (or to the top level / inbox / global tags).
     */
    public const MODE_LIFT = 'lift';

    /**
     * Delete the project with all subprojects and their tasks (into the trash).
     */
    public const MODE_CASCADE = 'cascade';

    public function handle(Actor $actor, Project $project, string $mode = self::MODE_LIFT): void
    {
        $lineage = $project->lineageIds();

        DB::transaction(function () use ($actor, $project, $mode) {
            if ($mode === self::MODE_CASCADE) {
                $subtree = $project->subtreeIds();
                Task::query()->whereIn('project_id', $subtree)->delete();
                Doc::query()->whereIn('project_id', $subtree)->delete();
                DocFolder::query()->whereIn('project_id', $subtree)->delete();
                Tag::query()->whereIn('project_id', $subtree)->delete();
                Project::query()->whereIn('id', $subtree)->delete();

                return;
            }

            $move = app(MoveProject::class);
            foreach ($project->children()->get() as $child) {
                $move->handle($actor, $child, $project->parent_id);
            }

            Task::query()->where('project_id', $project->id)->update(['project_id' => $project->parent_id]);
            Doc::withTrashed()->where('project_id', $project->id)->update(['project_id' => $project->parent_id]);
            DocFolder::withTrashed()->where('project_id', $project->id)->update(['project_id' => $project->parent_id]);
            Tag::query()->where('project_id', $project->id)->update(['project_id' => $project->parent_id]);

            $project->delete();
        });

        LiveUpdates::publish($actor->user->id, 'project', $project->id, 'deleted', $lineage);
    }
}
