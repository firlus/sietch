<?php

namespace Tests\Feature\Mail;

use App\Actions\Mail\SyncMailbox;
use App\Models\Mail;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fakes\FakeMailClient;
use Tests\TestCase;

class MailActionsTest extends TestCase
{
    use RefreshDatabase;

    private FakeMailClient $server;

    private User $user;

    private Mail $mail;

    protected function setUp(): void
    {
        parent::setUp();
        [$clients] = $this->fakeMail();
        $this->user = $this->workspaceUser();
        $mailbox = Mailbox::factory()->create(['user_id' => $this->user->id, 'imap_host' => 'imap.example.test', 'imap_username' => 'me@example.test']);
        $this->server = $clients->for('imap.example.test', 'me@example.test');
        $this->server->deliver('INBOX', FakeMailClient::message('a@example.test', 'me@example.test', 'Hallo', messageId: 'hallo@example.test'));
        app(SyncMailbox::class)->handle($mailbox);
        $this->mail = Mail::query()->sole();
    }

    public function test_marking_read_writes_the_seen_flag_to_the_server(): void
    {
        $this->actingAs($this->user)->patch("/mails/{$this->mail->id}", ['is_read' => true])->assertRedirect();

        $this->assertTrue($this->mail->refresh()->is_read);
        $this->assertSame([1 => ['\\Seen']], $this->server->fetchFlags('INBOX', [1]));
    }

    public function test_archiving_moves_the_message_and_unarchiving_brings_it_back(): void
    {
        $this->actingAs($this->user)->patch('/mails', ['ids' => [$this->mail->id], 'is_archived' => true])->assertRedirect();

        $this->assertTrue($this->mail->refresh()->is_archived);
        $this->assertSame([], $this->server->uidsIn('INBOX'));
        $this->assertCount(1, $this->server->uidsIn('Archive'));

        $this->actingAs($this->user)->patch("/mails/{$this->mail->id}", ['is_archived' => false])->assertRedirect();
        $this->assertFalse($this->mail->refresh()->is_archived);
        $this->assertCount(1, $this->server->uidsIn('INBOX'));
    }

    public function test_trash_and_restore_move_the_message_on_the_server(): void
    {
        $this->actingAs($this->user)->delete("/mails/{$this->mail->id}")->assertRedirect();
        $this->assertSoftDeleted($this->mail);
        $this->assertCount(1, $this->server->uidsIn('Trash'));

        $this->actingAs($this->user)->post("/mails/{$this->mail->id}/restore")->assertRedirect();
        $this->assertNotSoftDeleted($this->mail);
        $this->assertCount(1, $this->server->uidsIn('INBOX'));
    }

    public function test_choosing_a_project_by_hand_counts_as_manual(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->patch("/mails/{$this->mail->id}", ['project_id' => $project->id])->assertRedirect();

        $this->mail->refresh();
        $this->assertSame($project->id, $this->mail->project_id);
        $this->assertSame('manual', $this->mail->project_source);
        $this->assertSame('updated', $this->mail->activities()->latest('id')->first()->event);
    }

    public function test_other_users_mail_is_out_of_reach(): void
    {
        $other = User::factory()->create();

        $this->actingAs($other)->patch("/mails/{$this->mail->id}", ['is_read' => true])->assertNotFound();
        $this->actingAs($other)->delete("/mails/{$this->mail->id}")->assertNotFound();
        $this->actingAs($other)->patch('/mails', ['ids' => [$this->mail->id], 'is_read' => true])->assertNotFound();
    }
}
