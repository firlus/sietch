<?php

namespace App\Models\Concerns;

use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * For every entity type that lives in at most one project. Membership is
 * inherited upwards: querying a project includes everything in its subtree.
 *
 * @property string|null $project_id
 */
trait BelongsToProject
{
    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Entities in the given project, including all of its subprojects unless
     * `$includeDescendants` is false.
     *
     * @param  Builder<static>  $query
     */
    public function scopeInProject(Builder $query, Project|string $project, bool $includeDescendants = true): void
    {
        $projectId = $project instanceof Project ? $project->id : $project;

        if (! $includeDescendants) {
            $query->where($this->qualifyColumn('project_id'), $projectId);

            return;
        }

        $query->whereIn($this->qualifyColumn('project_id'), function (QueryBuilder $subquery) use ($projectId) {
            $subquery->select('descendant_id')->from('project_paths')->where('ancestor_id', $projectId);
        });
    }

    /**
     * IDs of the entity's project and all ancestors: every project the entity counts towards.
     *
     * @return array<int, string>
     */
    public function projectLineageIds(): array
    {
        return Project::lineageIdsFor($this->project_id);
    }
}
