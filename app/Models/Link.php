<?php

namespace App\Models;

use App\Enums\LinkKind;
use Database\Factories\LinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A connection between two entities. Shown on both sides without direction.
 * `origin` names the text field a mention came from ("description", "body",
 * "comment:{id}"); manual links use an empty origin.
 *
 * @property string $id
 * @property int $user_id
 * @property string $source_type
 * @property string $source_id
 * @property string $target_type
 * @property string $target_id
 * @property LinkKind $kind
 * @property string $origin
 */
#[Fillable(['user_id', 'source_type', 'source_id', 'target_type', 'target_id', 'kind', 'origin'])]
class Link extends Model
{
    /** @use HasFactory<LinkFactory> */
    use HasFactory, HasUlids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'origin' => '',
    ];

    /**
     * The other side of this link, seen from the given entity.
     *
     * @return array{type: string, id: string}
     */
    public function counterpart(string $type, string $id): array
    {
        return $this->source_type === $type && $this->source_id === $id
            ? ['type' => $this->target_type, 'id' => $this->target_id]
            : ['type' => $this->source_type, 'id' => $this->source_id];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => LinkKind::class,
        ];
    }
}
