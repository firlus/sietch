<?php

namespace Database\Factories;

use App\Models\Mailbox;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Mailbox>
 */
class MailboxFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $email = fake()->unique()->userName().'@example.test';

        return [
            'user_id' => User::factory(),
            'name' => fake()->words(2, true),
            'email' => $email,
            'from_name' => fake()->name(),
            'imap_host' => 'imap.example.test',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'imap_username' => $email,
            'imap_password' => 'secret',
            'smtp_host' => 'smtp.example.test',
            'smtp_port' => 587,
            'smtp_encryption' => 'starttls',
            'smtp_username' => null,
            'smtp_password' => null,
            'project_id' => null,
            'position' => fake()->randomFloat(2, 1, 100),
        ];
    }
}
