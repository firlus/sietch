<?php

namespace Tests\Feature\Mail;

use App\Models\Mailbox;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MailboxTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Privat',
            'email' => 'me@example.test',
            'from_name' => 'Michi',
            'imap_host' => 'imap.example.test',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'imap_username' => 'me@example.test',
            'imap_password' => 'geheim',
            'smtp_host' => 'smtp.example.test',
            'smtp_port' => 587,
            'smtp_encryption' => 'starttls',
            ...$overrides,
        ];
    }

    public function test_a_mailbox_is_created_with_an_encrypted_password_that_never_reaches_the_page(): void
    {
        $this->fakeMail();
        $user = $this->workspaceUser();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post('/settings/mailboxes', $this->payload(['project_id' => $project->id]))->assertRedirect();

        $mailbox = Mailbox::query()->sole();
        $this->assertSame('Privat', $mailbox->name);
        $this->assertSame($project->id, $mailbox->project_id);
        $this->assertSame('geheim', $mailbox->imap_password);
        $this->assertNotSame('geheim', DB::table('mailboxes')->value('imap_password'));

        $response = $this->actingAs($user)->get('/settings/mailboxes')->assertInertia(fn (Assert $page) => $page->has('mailboxSettings', 1)->where('mailboxes.0.name', 'Privat'));
        $this->assertStringNotContainsString('geheim', $response->getContent());
    }

    public function test_an_empty_password_on_update_keeps_the_stored_one(): void
    {
        $this->fakeMail();
        $user = $this->workspaceUser();
        $mailbox = Mailbox::factory()->create(['user_id' => $user->id, 'imap_password' => 'alt']);

        $this->actingAs($user)->patch("/settings/mailboxes/{$mailbox->id}", ['name' => 'Arbeit', 'imap_password' => ''])->assertRedirect();

        $mailbox->refresh();
        $this->assertSame('Arbeit', $mailbox->name);
        $this->assertSame('alt', $mailbox->imap_password);
    }

    public function test_a_failing_connection_is_reported_and_nothing_is_saved(): void
    {
        [$clients] = $this->fakeMail();
        $clients->for('imap.example.test', 'me@example.test')->failing = true;
        $user = $this->workspaceUser();

        $this->actingAs($user)->post('/settings/mailboxes', $this->payload())->assertSessionHasErrors('imap_host');
        $this->actingAs($user)->post('/settings/mailboxes/test', $this->payload())->assertSessionHasErrors('imap_host');

        $this->assertSame(0, Mailbox::query()->count());
    }

    public function test_foreign_projects_and_mailboxes_are_out_of_reach(): void
    {
        $this->fakeMail();
        $user = $this->workspaceUser();
        $other = User::factory()->create();
        $foreignProject = Project::factory()->create(['user_id' => $other->id]);
        $foreignMailbox = Mailbox::factory()->create(['user_id' => $other->id]);

        $this->actingAs($user)->post('/settings/mailboxes', $this->payload(['project_id' => $foreignProject->id]))->assertSessionHasErrors('project_id');
        $this->actingAs($user)->patch("/settings/mailboxes/{$foreignMailbox->id}", ['name' => 'x'])->assertNotFound();
        $this->actingAs($user)->delete("/settings/mailboxes/{$foreignMailbox->id}")->assertNotFound();
    }

    public function test_a_mailbox_can_be_deleted(): void
    {
        $this->fakeMail();
        $user = $this->workspaceUser();
        $mailbox = Mailbox::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->delete("/settings/mailboxes/{$mailbox->id}")->assertRedirect();

        $this->assertModelMissing($mailbox);
    }
}
