<?php

namespace App\Mcp\Tools\Tasks;

use App\Enums\RecurrenceMode;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

trait TaskFieldsSchema
{
    /**
     * Editable task fields, shared by tasks_create and tasks_update.
     *
     * @return array<string, Type>
     */
    protected function taskFields(JsonSchema $schema): array
    {
        return [
            'description' => $schema->string()->description('Markdown description. Null clears it.')->nullable(),
            'status' => $schema->string()->enum(TaskStatus::values())->description('backlog, todo (open), progress (in progress), waiting, done, canceled.'),
            'priority' => $schema->string()->enum(TaskPriority::values())->description('none, low, medium, high, urgent.'),
            'project_id' => $schema->string()->description('Project ID or exact project name. Null = inbox (no project). The task then also counts towards every parent project.')->nullable(),
            'parent_id' => $schema->string()->description('Make this a subtask of the given task (ULID or key like TSK-12). Null = top-level task.')->nullable(),
            'due_date' => $schema->string()->description('Due date as YYYY-MM-DD. Null clears it.')->nullable(),
            'due_time' => $schema->string()->description('Due time as HH:MM (24h), only together with due_date. Null = all day.')->nullable(),
            'start_date' => $schema->string()->description('Optional start date as YYYY-MM-DD.')->nullable(),
            'duration_minutes' => $schema->integer()->description('Planned duration in minutes (1–10080).')->nullable(),
            'recurrence_rule' => $schema->string()->description('Repeat: preset (daily, weekdays, weekly, biweekly, monthly, quarterly, yearly) or an RRULE like FREQ=WEEKLY;BYDAY=MO,TH. Completing a recurring task moves it to the next date. Null stops repeating.')->nullable(),
            'recurrence_mode' => $schema->string()->enum(array_column(RecurrenceMode::cases(), 'value'))->description('fixed = next date follows the schedule; after_completion = counted from the completion day.'),
            'tag_ids' => $schema->array()->items($schema->string())->description('Replaces all labels. Tag IDs or names; project labels only fit tasks inside that project.'),
        ];
    }
}
