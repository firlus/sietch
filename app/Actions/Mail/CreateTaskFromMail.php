<?php

namespace App\Actions\Mail;

use App\Actions\Links\LinkEntities;
use App\Actions\Tasks\CreateTask;
use App\Enums\LinkKind;
use App\Models\Link;
use App\Models\Mail;
use App\Models\Task;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateTaskFromMail
{
    public function __construct(private readonly CreateTask $createTask) {}

    /**
     * A task for a mail: in the mail's project (or the inbox), mentioning the mail with a short
     * quote, and linked to it as "created from".
     *
     * @param  array{title?: string|null, project_id?: string|null, due_date?: string|null, priority?: string|null, description_append?: string|null}  $input
     */
    public function handle(Actor $actor, Mail $mail, array $input = []): Task
    {
        $title = trim((string) ($input['title'] ?? '')) ?: self::defaultTitle($mail);
        $quote = Str::limit(trim((string) preg_replace('/\s+/u', ' ', $mail->plainText())), 500);
        $description = "[[mail:{$mail->id}]]".($quote !== '' ? "\n\n> {$quote}" : '');
        if (trim((string) ($input['description_append'] ?? '')) !== '') {
            $description .= "\n\n".trim((string) $input['description_append']);
        }

        return DB::transaction(function () use ($actor, $mail, $input, $title, $description) {
            $task = $this->createTask->handle($actor, array_filter([
                'title' => $title,
                'description' => $description,
                'project_id' => array_key_exists('project_id', $input) ? $input['project_id'] : $mail->project_id,
                'due_date' => $input['due_date'] ?? null,
                'priority' => $input['priority'] ?? null,
            ], fn ($value) => $value !== null));

            Link::query()->create([
                'user_id' => $actor->user->id,
                'source_type' => $task->getMorphClass(),
                'source_id' => $task->id,
                'target_type' => $mail->getMorphClass(),
                'target_id' => $mail->id,
                'kind' => LinkKind::CreatedFrom,
            ]);
            LinkEntities::record($actor, $mail, $task, 'linked');
            LiveUpdates::publish($actor->user->id, Mail::TYPE, $mail->id, 'updated', array_filter([$mail->project_id]));

            return $task;
        });
    }

    /**
     * The subject without reply and forward prefixes, else "Mail von {Absender}".
     */
    public static function defaultTitle(Mail $mail): string
    {
        $subject = trim((string) preg_replace('/^(\s*(re|aw|antw|fwd?|wg)\s*:\s*)+/i', '', $mail->subject));

        return $subject !== '' ? Str::limit($subject, 250, '') : 'Mail von '.($mail->from_name ?: $mail->from_email);
    }
}
