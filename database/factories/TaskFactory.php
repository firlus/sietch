<?php

namespace Database\Factories;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'number' => fake()->unique()->numberBetween(1000, 9_999_999),
            'title' => fake()->sentence(4),
            'description' => null,
            'status' => TaskStatus::Todo,
            'priority' => TaskPriority::None,
            'position' => fake()->randomFloat(2, 1, 1000),
        ];
    }

    public function inProject(Project $project): static
    {
        return $this->state(fn () => ['user_id' => $project->user_id, 'project_id' => $project->id]);
    }

    public function done(): static
    {
        return $this->state(fn () => ['status' => TaskStatus::Done, 'completed_at' => now()]);
    }

    public function due(string $date): static
    {
        return $this->state(fn () => ['due_date' => $date]);
    }
}
