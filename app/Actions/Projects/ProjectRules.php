<?php

namespace App\Actions\Projects;

use App\Enums\LabelColor;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Validation rules shared by the project actions.
 */
final class ProjectRules
{
    /**
     * @return array<string, mixed>
     */
    public static function create(User $user): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'emoji' => ['nullable', 'string', 'max:32'],
            'color' => ['sometimes', 'string', 'regex:'.LabelColor::paletteOrHexPattern()],
            'parent_id' => ['nullable', 'string', self::ownedProject($user)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function update(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'emoji' => ['sometimes', 'nullable', 'string', 'max:32'],
            'color' => ['sometimes', 'string', 'regex:'.LabelColor::paletteOrHexPattern()],
            'include_subproject_docs' => ['sometimes', 'boolean'],
        ];
    }

    public static function ownedProject(User $user): Exists
    {
        return Rule::exists('projects', 'id')->where('user_id', $user->id)->whereNull('deleted_at');
    }
}
