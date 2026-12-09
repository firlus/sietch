<?php

namespace Database\Factories;

use App\Models\Mail;
use App\Models\Mailbox;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Mail>
 */
class MailFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $messageId = fake()->unique()->uuid().'@example.test';
        $body = fake()->paragraph();

        return [
            'mailbox_id' => Mailbox::factory(),
            'mail_folder_id' => null,
            'uid' => null,
            'message_id' => $messageId,
            'in_reply_to' => null,
            'references' => [],
            'thread_key' => $messageId,
            'subject' => fake()->sentence(4),
            'from_name' => fake()->name(),
            'from_email' => fake()->safeEmail(),
            'to' => [['email' => 'me@example.test', 'name' => '']],
            'cc' => [],
            'date' => now()->subMinutes(fake()->numberBetween(1, 5000)),
            'snippet' => mb_substr($body, 0, 200),
            'text_body' => $body,
            'html_body' => null,
            'is_read' => true,
            'is_archived' => false,
            'direction' => 'in',
            'project_id' => null,
            'project_source' => null,
        ];
    }

    /**
     * A mail belongs to the user of its mailbox.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (Mail $mail) {
            $mail->user_id ??= Mailbox::query()->whereKey($mail->mailbox_id)->value('user_id');
        });
    }

    public function unread(): static
    {
        return $this->state(['is_read' => false]);
    }

    public function archived(): static
    {
        return $this->state(['is_archived' => true]);
    }

    public function sent(): static
    {
        return $this->state(['direction' => 'out', 'is_read' => true]);
    }

    public function inProject(string $projectId): static
    {
        return $this->state(['project_id' => $projectId, 'project_source' => 'manual']);
    }
}
