<?php

namespace App\Actions\Settings;

use App\Enums\TaskLayout;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class UpdatePreferences
{
    /**
     * Store the user's app preferences (currently the default task layout).
     *
     * @param  array{task_layout?: string}  $input
     */
    public function handle(User $user, array $input): User
    {
        $data = Validator::make($input, [
            'task_layout' => ['sometimes', 'required', Rule::enum(TaskLayout::class)],
        ])->validate();

        $user->forceFill($data)->save();

        return $user;
    }
}
