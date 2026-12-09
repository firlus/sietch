<?php

namespace App\Actions\Mail;

use App\Actions\Docs\UpdateDoc;
use App\Models\Mail;
use App\Models\Mailbox;
use App\Support\Actor;
use App\Support\LiveUpdates;
use App\Support\MailProjectResolver;

class ApplyMailboxRules
{
    public function __construct(private readonly MailProjectResolver $resolver) {}

    /**
     * Re-assign the mailbox's existing mail by its rules and default project. Mails placed by hand
     * are never touched.
     *
     * @return int Number of mails that changed project.
     */
    public function handle(Actor $actor, Mailbox $mailbox): int
    {
        $this->resolver->flush();
        $changed = 0;
        $projectIds = [];

        Mail::query()->where('mailbox_id', $mailbox->id)
            ->where(fn ($query) => $query->whereNull('project_source')->orWhere('project_source', '!=', 'manual'))
            ->orderBy('date')
            ->chunkById(200, function ($mails) use ($actor, $mailbox, &$changed, &$projectIds) {
                foreach ($mails as $mail) {
                    $assignment = $this->resolver->resolve($mailbox, $mail);
                    if ($assignment['project_id'] === $mail->project_id) {
                        continue;
                    }
                    $projectIds[] = $mail->project_id;
                    $projectIds[] = $assignment['project_id'];
                    $mail->recordActivity($actor, 'updated', ['project_id' => ['from' => UpdateDoc::projectName($mail->project_id), 'to' => UpdateDoc::projectName($assignment['project_id'])]]);
                    $mail->forceFill(['project_id' => $assignment['project_id'], 'project_source' => $assignment['source']])->save();
                    $changed++;
                }
            });

        LiveUpdates::publish($actor->user->id, Mail::TYPE, $mailbox->id, 'updated', array_values(array_unique(array_filter($projectIds))));

        return $changed;
    }
}
