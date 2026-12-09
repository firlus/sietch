<?php

namespace App\Actions\Mail;

use App\Actions\Projects\ProjectRules;
use App\Models\MailboxRule;
use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Validation rules for mailbox rules.
 */
final class MailboxRuleRules
{
    /**
     * @return array<string, mixed>
     */
    public static function create(User $user): array
    {
        return [
            'field' => ['required', Rule::in(['from', 'to'])],
            'pattern' => ['required', 'string', 'max:255', 'regex:'.MailboxRule::PATTERN],
            'project_id' => ['required', 'string', ProjectRules::ownedProject($user)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function update(User $user): array
    {
        return array_map(fn (array $rules) => ['sometimes', ...$rules], self::create($user));
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return ['pattern.regex' => 'Gib eine Adresse (name@firma.de) oder eine Domain (*@firma.de) an.'];
    }
}
