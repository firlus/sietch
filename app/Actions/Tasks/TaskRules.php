<?php

namespace App\Actions\Tasks;

use App\Actions\Projects\ProjectRules;
use App\Enums\RecurrenceMode;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\User;
use App\Support\Recurrence;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Validation rules shared by the task actions (web and MCP).
 */
final class TaskRules
{
    /**
     * @return array<string, mixed>
     */
    public static function create(User $user): array
    {
        return [
            'title' => ['required', 'string', 'max:500'],
            ...self::fields($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function update(User $user): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:500'],
            ...self::fields($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function fields(User $user): array
    {
        return [
            'description' => ['sometimes', 'nullable', 'string', 'max:100000'],
            'status' => ['sometimes', Rule::enum(TaskStatus::class)],
            'priority' => ['sometimes', Rule::enum(TaskPriority::class)],
            'project_id' => ['sometimes', 'nullable', 'string', ProjectRules::ownedProject($user)],
            'parent_id' => ['sometimes', 'nullable', 'string', Rule::exists('tasks', 'id')->where('user_id', $user->id)->whereNull('deleted_at')],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'due_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'duration_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10080'],
            'recurrence_rule' => ['sometimes', 'nullable', 'string', 'max:255', self::validRecurrence()],
            'recurrence_mode' => ['sometimes', Rule::enum(RecurrenceMode::class)],
            'position' => ['sometimes', 'numeric'],
            'tag_ids' => ['sometimes', 'array'],
            'tag_ids.*' => ['string', Rule::exists('tags', 'id')->where('user_id', $user->id)],
        ];
    }

    private static function validRecurrence(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (is_string($value) && $value !== '' && ! Recurrence::isValid($value)) {
                $fail('Die Wiederholung ist ungültig. Nutze ein Preset (daily, weekdays, weekly, biweekly, monthly, quarterly, yearly) oder eine RRULE wie FREQ=WEEKLY;BYDAY=MO.');
            }
        };
    }
}
