<?php

namespace Database\Factories;

use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Doc>
 */
class DocFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(3),
            'body' => fake()->paragraphs(2, true),
            'position' => fake()->randomFloat(2, 1, 1000),
        ];
    }

    public function inProject(Project $project): static
    {
        return $this->state(fn () => ['user_id' => $project->user_id, 'project_id' => $project->id]);
    }

    public function inFolder(DocFolder $folder): static
    {
        return $this->state(fn () => ['user_id' => $folder->user_id, 'project_id' => $folder->project_id, 'folder_id' => $folder->id]);
    }
}
