<?php

namespace Database\Factories;

use App\Enums\LabelColor;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'parent_id' => null,
            'name' => fake()->unique()->words(2, true),
            'emoji' => null,
            'color' => fake()->randomElement(LabelColor::values()),
            'position' => fake()->randomFloat(2, 1, 100),
        ];
    }

    /**
     * Keep the closure table in sync, like CreateProject does.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Project $project) {
            $paths = DB::table('project_paths')
                ->where('descendant_id', $project->parent_id)
                ->get(['ancestor_id', 'depth'])
                ->map(fn (object $path) => ['ancestor_id' => $path->ancestor_id, 'descendant_id' => $project->id, 'depth' => $path->depth + 1])
                ->push(['ancestor_id' => $project->id, 'descendant_id' => $project->id, 'depth' => 0]);

            DB::table('project_paths')->insert($paths->all());
        });
    }

    public function childOf(Project $parent): static
    {
        return $this->state(fn () => ['user_id' => $parent->user_id, 'parent_id' => $parent->id]);
    }

    public function archived(): static
    {
        return $this->state(fn () => ['archived_at' => now()]);
    }
}
