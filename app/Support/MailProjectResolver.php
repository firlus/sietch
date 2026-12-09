<?php

namespace App\Support;

use App\Models\Mail;
use App\Models\Mailbox;

/**
 * Decides which project a newly arrived mail belongs to.
 */
class MailProjectResolver
{
    /**
     * Replies follow their conversation; otherwise the mailbox's default project, else the inbox.
     *
     * @return array{project_id: string|null, source: string|null}
     */
    public function resolve(Mailbox $mailbox, Mail $mail): array
    {
        $threadProject = Mail::query()
            ->where('user_id', $mail->user_id)
            ->where('thread_key', $mail->thread_key)
            ->whereNotNull('project_id')
            ->latest('date')
            ->value('project_id');
        if ($threadProject !== null) {
            return ['project_id' => $threadProject, 'source' => 'thread'];
        }

        if ($mailbox->project_id !== null) {
            return ['project_id' => $mailbox->project_id, 'source' => 'mailbox'];
        }

        return ['project_id' => null, 'source' => null];
    }
}
