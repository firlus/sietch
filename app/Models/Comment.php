<?php

namespace App\Models;

use App\Enums\ActorType;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A markdown comment on any entity, written by the user or an agent.
 *
 * @property string $id
 * @property int $user_id
 * @property string $body
 * @property ActorType $actor_type
 * @property string $actor_name
 * @property string|null $oauth_client_id
 */
#[Fillable(['user_id', 'body', 'actor_type', 'actor_name', 'oauth_client_id'])]
class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory, HasUlids;

    /**
     * @return MorphTo<Model, $this>
     */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'actor_type' => ActorType::class,
        ];
    }
}
