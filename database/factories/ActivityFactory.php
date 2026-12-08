<?php

namespace Database\Factories;

use App\Enums\ActorType;
use App\Models\Activity;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject_type' => 'task',
            'subject_id' => Task::factory(),
            'user_id' => fn (array $attributes) => Task::query()->whereKey($attributes['subject_id'])->value('user_id'),
            'event' => 'updated',
            'changes' => null,
            'actor_type' => ActorType::User,
            'actor_name' => fake()->name(),
        ];
    }
}
