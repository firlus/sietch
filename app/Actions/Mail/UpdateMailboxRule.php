<?php

namespace App\Actions\Mail;

use App\Models\MailboxRule;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\Validator;

class UpdateMailboxRule
{
    /**
     * Change field, pattern or project of a rule.
     *
     * @param  array{field?: string, pattern?: string, project_id?: string}  $input
     */
    public function handle(Actor $actor, MailboxRule $rule, array $input): MailboxRule
    {
        if (array_key_exists('pattern', $input)) {
            $input['pattern'] = strtolower(trim((string) $input['pattern']));
        }
        $data = Validator::make($input, MailboxRuleRules::update($actor->user), MailboxRuleRules::messages())->validate();

        $rule->fill($data)->save();
        LiveUpdates::publish($actor->user->id, 'mailbox', $rule->mailbox_id, 'updated');

        return $rule;
    }
}
