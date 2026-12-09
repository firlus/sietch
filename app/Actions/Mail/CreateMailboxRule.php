<?php

namespace App\Actions\Mail;

use App\Models\Mailbox;
use App\Models\MailboxRule;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\Validator;

class CreateMailboxRule
{
    public function __construct(private readonly MoveMailboxRule $moveRule) {}

    /**
     * Add a rule, by default as the last one (lowest priority).
     *
     * @param  array{field?: string, pattern?: string, project_id?: string, before?: string|null, after?: string|null}  $input
     */
    public function handle(Actor $actor, Mailbox $mailbox, array $input): MailboxRule
    {
        $input['pattern'] = strtolower(trim((string) ($input['pattern'] ?? '')));
        $data = Validator::make($input, MailboxRuleRules::create($actor->user), MailboxRuleRules::messages())->validate();

        $rule = $mailbox->rules()->make($data);
        $rule->position = (float) MailboxRule::query()->where('mailbox_id', $mailbox->id)->max('position') + 1;
        $rule->save();

        if (! empty($input['before']) || ! empty($input['after'])) {
            $this->moveRule->handle($actor, $rule, $input['before'] ?? null, $input['after'] ?? null);
        }

        LiveUpdates::publish($actor->user->id, 'mailbox', $mailbox->id, 'updated');

        return $rule->refresh();
    }
}
