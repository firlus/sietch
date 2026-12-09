<?php

namespace App\Support;

use App\Enums\ActorType;
use App\Models\User;

/**
 * Who performs the current change: the signed-in person, or an agent acting
 * for them through an MCP client. Recorded on activities and comments.
 */
final readonly class Actor
{
    public function __construct(
        public User $user,
        public ActorType $type,
        public string $name,
        public ?string $clientId = null,
    ) {}

    public static function user(User $user): self
    {
        return new self($user, ActorType::User, $user->name);
    }

    public static function agent(User $user, string $clientName, ?string $clientId = null): self
    {
        return new self($user, ActorType::Agent, $clientName, $clientId);
    }

    /**
     * Sietch acting on its own, e.g. a mailbox sync ("Privat" received a mail).
     */
    public static function system(User $user, string $name): self
    {
        return new self($user, ActorType::System, $name);
    }

    /**
     * @return array{actor_type: string, actor_name: string, oauth_client_id: string|null}
     */
    public function attributes(): array
    {
        return [
            'actor_type' => $this->type->value,
            'actor_name' => $this->name,
            'oauth_client_id' => $this->clientId,
        ];
    }
}
