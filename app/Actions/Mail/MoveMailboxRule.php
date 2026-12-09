<?php

namespace App\Actions\Mail;

use App\Models\MailboxRule;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Validation\ValidationException;

class MoveMailboxRule
{
    /**
     * Put the rule directly before or after another rule of the same mailbox.
     */
    public function handle(Actor $actor, MailboxRule $rule, ?string $beforeId = null, ?string $afterId = null): MailboxRule
    {
        $siblings = MailboxRule::query()->where('mailbox_id', $rule->mailbox_id)->whereKeyNot($rule->id)->orderBy('position')->get()->values();
        $anchorId = $beforeId ?? $afterId;
        $index = $siblings->search(fn (MailboxRule $sibling) => $sibling->id === $anchorId);
        if ($anchorId === null || $index === false) {
            throw ValidationException::withMessages(['before' => 'Die Bezugsregel gehört nicht zu diesem Postfach.']);
        }

        $insertAt = $beforeId !== null ? $index : $index + 1;
        $siblings->splice($insertAt, 0, [$rule]);
        foreach ($siblings as $position => $sibling) {
            if ($sibling->position !== (float) ($position + 1)) {
                $sibling->forceFill(['position' => $position + 1])->save();
            }
        }

        LiveUpdates::publish($actor->user->id, 'mailbox', $rule->mailbox_id, 'updated');

        return $rule->refresh();
    }
}
