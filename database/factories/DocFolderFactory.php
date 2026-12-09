<?php

namespace Database\Factories;

use App\Models\DocFolder;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocFolder>
 */
class DocFolderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->words(2, true),
            'position' => fake()->randomFloat(2, 1, 1000),
        ];
    }

    public function inProject(Project $project): static
    {
        return $this->state(fn () => ['user_id' => $project->user_id, 'project_id' => $project->id]);
    }

    public function childOf(DocFolder $parent): static
    {
        return $this->state(fn () => ['user_id' => $parent->user_id, 'project_id' => $parent->project_id, 'parent_id' => $parent->id]);
    }
}
