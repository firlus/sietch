<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\Validator;

class UpdateProject
{
    /**
     * Rename the project or change its emoji, color or task layout.
     *
     * @param  array{name?: string, emoji?: string|null, color?: string, task_layout?: string|null}  $input
     */
    public function handle(Actor $actor, Project $project, array $input): Project
    {
        $data = Validator::make($input, ProjectRules::update())->validate();

        $project->fill($data)->save();

        LiveUpdates::publish($actor->user->id, 'project', $project->id, 'updated', [$project->id]);

        return $project;
    }
}
