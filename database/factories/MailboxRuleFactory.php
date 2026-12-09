<?php

namespace Database\Factories;

use App\Models\Mailbox;
use App\Models\MailboxRule;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MailboxRule>
 */
class MailboxRuleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mailbox_id' => Mailbox::factory(),
            'field' => 'from',
            'pattern' => strtolower(fake()->safeEmail()),
            'project_id' => fn (array $attributes) => Project::factory()->create(['user_id' => Mailbox::query()->whereKey($attributes['mailbox_id'])->value('user_id')])->id,
            'position' => fake()->randomFloat(2, 1, 100),
        ];
    }
}
