<?php

namespace App\Actions\Tags;

use App\Enums\LabelColor;
use App\Models\Tag;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class UpdateTag
{
    /**
     * @param  array{name?: string, color?: string}  $input
     */
    public function handle(Actor $actor, Tag $tag, array $input): Tag
    {
        $data = Validator::make($input, [
            'name' => ['sometimes', 'required', 'string', 'max:60'],
            'color' => ['sometimes', 'string', Rule::in(LabelColor::values())],
        ])->validate();

        if (isset($data['name'])) {
            CreateTag::ensureNameIsFree($tag->user_id, $tag->project_id, $data['name'], $tag->id);
        }

        $tag->fill($data)->save();

        LiveUpdates::publish($actor->user->id, 'tag', $tag->id, 'updated', [$tag->project_id], [$tag->id]);

        return $tag;
    }
}
