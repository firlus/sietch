<?php

namespace App\Support;

use App\Models\Mail;
use App\Models\Mailbox;
use App\Models\MailboxRule;
use Illuminate\Database\Eloquent\Collection;

/**
 * Decides which project an arriving mail belongs to: the first matching rule of its mailbox,
 * then the conversation's project, then the mailbox's default project, else the inbox.
 */
class MailProjectResolver
{
    /** @var array<string, Collection<int, MailboxRule>> */
    private array $rules = [];

    /**
     * @return array{project_id: string|null, source: string|null}
     */
    public function resolve(Mailbox $mailbox, Mail $mail): array
    {
        $rule = $this->matchingRule($mailbox, $mail);
        if ($rule !== null) {
            return ['project_id' => $rule->project_id, 'source' => 'rule'];
        }

        $threadProject = Mail::query()
            ->where('user_id', $mail->user_id)
            ->where('thread_key', $mail->thread_key)
            ->whereKeyNot($mail->getKey())
            ->whereNotNull('project_id')
            ->latest('date')
            ->value('project_id');
        if ($threadProject !== null) {
            return ['project_id' => $threadProject, 'source' => 'thread'];
        }

        if ($mailbox->project_id !== null && $mailbox->project()->whereNull('archived_at')->exists()) {
            return ['project_id' => $mailbox->project_id, 'source' => 'mailbox'];
        }

        return ['project_id' => null, 'source' => null];
    }

    public function matchingRule(Mailbox $mailbox, Mail $mail): ?MailboxRule
    {
        $rules = $this->rules[$mailbox->id] ??= $mailbox->rules()->with('project')->get();
        $from = [$mail->from_email];
        $to = [
            ...array_column($mail->to ?? [], 'email'),
            ...array_column($mail->cc ?? [], 'email'),
            ...($mail->delivered_to ?? []),
        ];

        foreach ($rules as $rule) {
            if ($rule->project === null || $rule->project->archived_at !== null) {
                continue;
            }
            if ($rule->matchesAny($rule->field === 'from' ? $from : $to)) {
                return $rule;
            }
        }

        return null;
    }

    /** Forget cached rules (after they changed). */
    public function flush(): void
    {
        $this->rules = [];
    }
}
