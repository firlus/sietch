<?php

namespace App\Mcp\Tools\MailboxRules;

use App\Mcp\Tools\SietchTool;
use App\Models\Mailbox;
use App\Models\MailboxRule;
use App\Models\User;
use App\Support\ProjectPaths;
use Illuminate\Validation\ValidationException;

/**
 * Shared lookups for the mailbox rule tools.
 */
abstract class MailboxRuleTool extends SietchTool
{
    protected function findRule(User $user, mixed $reference): MailboxRule
    {
        $rule = MailboxRule::query()->whereKey((string) $reference)->whereHas('mailbox', fn ($query) => $query->where('user_id', $user->id))->first();
        if ($rule === null) {
            throw ValidationException::withMessages(['rule' => "Keine Regel „{$reference}“ gefunden. Rufe mailbox_rules_list auf, um IDs zu sehen."]);
        }

        return $rule;
    }

    /**
     * @return array<string, mixed>
     */
    protected function presentRules(Mailbox $mailbox): array
    {
        return [
            'mailbox' => $mailbox->name,
            'rules' => $mailbox->rules()->get()->values()->map(fn (MailboxRule $rule, int $index) => [
                'id' => $rule->id,
                'priority' => $index + 1,
                'field' => $rule->field,
                'pattern' => $rule->pattern,
                'project_id' => $rule->project_id,
                'project_path' => ProjectPaths::path($mailbox->user_id, $rule->project_id),
            ])->all(),
            'fallback_project_id' => $mailbox->project_id,
        ];
    }
}
