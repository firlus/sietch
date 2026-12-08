<?php

namespace App\Models;

use App\Enums\ActorType;
use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One entry of an entity's history: what changed, and who (user or agent) changed it.
 *
 * @property string $id
 * @property string $event
 * @property array<string, array{from: mixed, to: mixed}>|null $changes
 * @property ActorType $actor_type
 * @property string $actor_name
 * @property Carbon $created_at
 */
#[Fillable(['user_id', 'event', 'changes', 'actor_type', 'actor_name', 'oauth_client_id'])]
class Activity extends Model
{
    /** @use HasFactory<ActivityFactory> */
    use HasFactory, HasUlids;

    public const UPDATED_AT = null;

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'actor_type' => ActorType::class,
        ];
    }
}
