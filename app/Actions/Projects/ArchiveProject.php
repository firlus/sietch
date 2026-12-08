<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Support\Actor;
use App\Support\LiveUpdates;

class ArchiveProject
{
    /**
     * Archive or restore a project together with all of its subprojects.
     */
    public function handle(Actor $actor, Project $project, bool $archived = true): Project
    {
        Project::query()->whereIn('id', $project->subtreeIds())->update(['archived_at' => $archived ? now() : null]);

        LiveUpdates::publish($actor->user->id, 'project', $project->id, $archived ? 'archived' : 'unarchived', [$project->id]);

        return $project->refresh();
    }
}
