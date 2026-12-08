<?php

namespace App\Actions\Tags;

use App\Actions\Projects\ProjectRules;
use App\Enums\LabelColor;
use App\Models\Tag;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CreateTag
{
    /**
     * @param  array{name?: string, color?: string, project_id?: string|null}  $input
     */
    public function handle(Actor $actor, array $input): Tag
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:60'],
            'color' => ['sometimes', 'string', Rule::in(LabelColor::values())],
            'project_id' => ['nullable', 'string', ProjectRules::ownedProject($actor->user)],
        ])->validate();

        $projectId = $data['project_id'] ?? null;
        $this->ensureNameIsFree($actor->user->id, $projectId, $data['name']);

        $tag = new Tag(['name' => $data['name'], 'color' => $data['color'] ?? 'gray', 'project_id' => $projectId]);
        $tag->user()->associate($actor->user);
        $tag->save();

        LiveUpdates::publish($actor->user->id, 'tag', $tag->id, 'created', [$projectId]);

        return $tag;
    }

    /**
     * Names are unique per scope (global, or one project), case-insensitively.
     */
    public static function ensureNameIsFree(int $userId, ?string $projectId, string $name, ?string $ignoreId = null): void
    {
        $taken = Tag::query()
            ->where('user_id', $userId)
            ->where('project_id', $projectId)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => "Das Label „{$name}“ gibt es hier schon."]);
        }
    }
}
