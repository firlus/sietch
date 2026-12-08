<?php

namespace Database\Factories;

use App\Enums\ActorType;
use App\Models\Comment;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Comment>
 */
class CommentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'commentable_type' => 'task',
            'commentable_id' => Task::factory(),
            'user_id' => fn (array $attributes) => Task::query()->whereKey($attributes['commentable_id'])->value('user_id'),
            'body' => fake()->paragraph(),
            'actor_type' => ActorType::User,
            'actor_name' => fake()->name(),
        ];
    }
}
