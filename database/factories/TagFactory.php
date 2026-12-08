<?php

namespace Database\Factories;

use App\Enums\LabelColor;
use App\Models\Project;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tag>
 */
class TagFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'project_id' => null,
            'name' => fake()->unique()->word(),
            'color' => fake()->randomElement(LabelColor::values()),
        ];
    }

    public function forProject(Project $project): static
    {
        return $this->state(fn () => ['user_id' => $project->user_id, 'project_id' => $project->id]);
    }
}
