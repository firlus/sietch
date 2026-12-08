<?php

namespace App\Events;

use App\Models\Project;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The single real-time signal of Sietch: "an entity of this type changed".
 *
 * It is broadcast on the owner's user channel (global views), on the
 * entity's project and every ancestor project (so parent project views
 * update too), and on every tag the entity carries. Pages subscribe to the
 * scopes they show via Inertia live props and reload just those props.
 */
class EntityChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public const NAME = 'entity.changed';

    /**
     * @param  array<int, string>  $projectIds  The entity's project and its ancestors, before and after the change.
     * @param  array<int, string>  $tagIds
     */
    public function __construct(
        public int $userId,
        public string $type,
        public string $id,
        public string $action,
        public array $projectIds = [],
        public array $tagIds = [],
    ) {}

    /**
     * @param  array<int, string|null>  $projectIds  Project IDs whose lineage should be notified.
     * @param  array<int, string>  $tagIds
     */
    public static function for(int $userId, string $type, string $id, string $action, array $projectIds = [], array $tagIds = []): self
    {
        $lineage = collect($projectIds)
            ->filter()
            ->unique()
            ->flatMap(fn (string $projectId) => Project::lineageIdsFor($projectId))
            ->unique()
            ->values()
            ->all();

        return new self($userId, $type, $id, $action, $lineage, array_values(array_unique($tagIds)));
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('users.'.$this->userId),
            ...array_map(fn (string $id) => new PrivateChannel('projects.'.$id), $this->projectIds),
            ...array_map(fn (string $id) => new PrivateChannel('tags.'.$id), $this->tagIds),
        ];
    }

    public function broadcastAs(): string
    {
        return self::NAME;
    }

    /**
     * @return array{type: string, id: string, action: string}
     */
    public function broadcastWith(): array
    {
        return ['type' => $this->type, 'id' => $this->id, 'action' => $this->action];
    }
}
