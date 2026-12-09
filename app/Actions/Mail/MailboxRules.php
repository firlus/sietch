<?php

namespace App\Actions\Mail;

use App\Actions\Projects\ProjectRules;
use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Validation rules shared by the mailbox actions.
 */
final class MailboxRules
{
    public const ENCRYPTIONS = ['ssl', 'starttls', 'none'];

    /**
     * @return array<string, mixed>
     */
    public static function create(User $user): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:120'],
            'imap_host' => ['required', 'string', 'max:255'],
            'imap_port' => ['required', 'integer', 'between:1,65535'],
            'imap_encryption' => ['required', Rule::in(self::ENCRYPTIONS)],
            'imap_username' => ['required', 'string', 'max:255'],
            'imap_password' => ['required', 'string', 'max:1000'],
            'smtp_host' => ['required', 'string', 'max:255'],
            'smtp_port' => ['required', 'integer', 'between:1,65535'],
            'smtp_encryption' => ['required', Rule::in(self::ENCRYPTIONS)],
            'smtp_username' => ['nullable', 'string', 'max:255'],
            'smtp_password' => ['nullable', 'string', 'max:1000'],
            'project_id' => ['nullable', 'string', ProjectRules::ownedProject($user)],
            'sync_enabled' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Like create, but every field is optional and an empty password keeps the stored one.
     *
     * @return array<string, mixed>
     */
    public static function update(User $user): array
    {
        return collect(self::create($user))
            ->map(fn (array $rules) => ['sometimes', ...$rules])
            ->merge([
                'imap_password' => ['sometimes', 'nullable', 'string', 'max:1000'],
            ])
            ->all();
    }
}
