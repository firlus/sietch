<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CreateProject
{
    /**
     * @param  array{name?: string, emoji?: string|null, color?: string, parent_id?: string|null, task_layout?: string|null}  $input
     */
    public function handle(Actor $actor, array $input): Project
    {
        $data = Validator::make($input, ProjectRules::create($actor->user))->validate();

        $project = DB::transaction(function () use ($actor, $data) {
            $parentId = $data['parent_id'] ?? null;

            $project = new Project([
                'parent_id' => $parentId,
                'name' => $data['name'],
                'emoji' => $data['emoji'] ?? null,
                'color' => $data['color'] ?? 'gray',
                'task_layout' => $data['task_layout'] ?? null,
                'position' => $this->nextPosition($actor->user->id, $parentId),
            ]);
            $project->user()->associate($actor->user);
            $project->save();

            $paths = DB::table('project_paths')
                ->where('descendant_id', $parentId)
                ->get(['ancestor_id', 'depth'])
                ->map(fn (object $path) => ['ancestor_id' => $path->ancestor_id, 'descendant_id' => $project->id, 'depth' => $path->depth + 1])
                ->push(['ancestor_id' => $project->id, 'descendant_id' => $project->id, 'depth' => 0]);

            DB::table('project_paths')->insert($paths->all());

            return $project;
        });

        LiveUpdates::publish($actor->user->id, 'project', $project->id, 'created', [$project->id]);

        return $project;
    }

    private function nextPosition(int $userId, ?string $parentId): float
    {
        $max = Project::query()->where('user_id', $userId)->where('parent_id', $parentId)->max('position');

        return $max === null ? 1.0 : (float) $max + 1;
    }
}
