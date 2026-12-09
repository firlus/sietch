<?php

namespace Database\Factories;

use App\Enums\LinkKind;
use App\Models\Link;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<Link>
 */
class LinkFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $source = Task::factory()->create();
        $target = Task::factory()->create(['user_id' => $source->user_id]);

        return [
            'user_id' => $source->user_id,
            'source_type' => 'task',
            'source_id' => $source->id,
            'target_type' => 'task',
            'target_id' => $target->id,
            'kind' => LinkKind::Related,
            'origin' => '',
        ];
    }

    public function between(Model $source, Model $target, LinkKind $kind = LinkKind::Related, string $origin = ''): static
    {
        return $this->state(fn () => [
            'user_id' => $source->getAttribute('user_id'),
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
            'target_type' => $target->getMorphClass(),
            'target_id' => $target->getKey(),
            'kind' => $kind,
            'origin' => $origin,
        ]);
    }
}
