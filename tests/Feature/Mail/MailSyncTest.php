<?php

namespace Tests\Feature\Mail;

use App\Actions\Mail\SyncMailbox;
use App\Models\Mail;
use App\Models\Mailbox;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Fakes\FakeMailClient;
use Tests\TestCase;

class MailSyncTest extends TestCase
{
    use RefreshDatabase;

    private FakeMailClient $server;

    private Mailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        [$clients] = $this->fakeMail();
        $user = $this->workspaceUser();
        $this->mailbox = Mailbox::factory()->create(['user_id' => $user->id, 'imap_host' => 'imap.example.test', 'imap_username' => 'me@example.test']);
        $this->server = $clients->for('imap.example.test', 'me@example.test');
    }

    private function sync(): int
    {
        return app(SyncMailbox::class)->handle($this->mailbox->refresh());
    }

    public function test_the_first_sync_imports_only_the_newest_messages_then_continues_incrementally(): void
    {
        foreach (range(1, SyncMailbox::INITIAL_LIMIT + 5) as $number) {
            $this->server->deliver('INBOX', FakeMailClient::message('a@example.test', 'me@example.test', "Mail {$number}"));
        }

        $this->assertSame(SyncMailbox::INITIAL_LIMIT, $this->sync());
        $this->assertFalse(Mail::query()->where('subject', 'Mail 5')->exists());
        $this->assertTrue(Mail::query()->where('subject', 'Mail 6')->exists());

        $this->server->deliver('INBOX', FakeMailClient::message('b@example.test', 'me@example.test', 'Neu'));
        $this->assertSame(1, $this->sync());
        $this->assertSame(0, $this->sync());
        $this->assertNotNull($this->mailbox->refresh()->last_synced_at);
    }

    public function test_new_mail_lands_in_the_default_project_or_the_inbox(): void
    {
        $this->server->deliver('INBOX', FakeMailClient::message('a@example.test', 'me@example.test', 'Ohne Projekt'));
        $this->sync();
        $this->assertNull(Mail::query()->where('subject', 'Ohne Projekt')->value('project_id'));

        $project = Project::factory()->create(['user_id' => $this->mailbox->user_id]);
        $this->mailbox->update(['project_id' => $project->id]);
        $this->server->deliver('INBOX', FakeMailClient::message('a@example.test', 'me@example.test', 'Mit Projekt'));
        $this->sync();

        $mail = Mail::query()->where('subject', 'Mit Projekt')->sole();
        $this->assertSame($project->id, $mail->project_id);
        $this->assertSame('mailbox', $mail->project_source);
        $this->assertSame('received', $mail->activities()->sole()->event);
        $this->assertSame('system', $mail->activities()->sole()->actor_type->value);
    }

    public function test_replies_share_the_thread_key_and_follow_the_conversation_project(): void
    {
        $this->server->deliver('INBOX', FakeMailClient::message('a@example.test', 'me@example.test', 'Frage', messageId: 'root@example.test'));
        $this->sync();
        $project = Project::factory()->create(['user_id' => $this->mailbox->user_id]);
        Mail::query()->update(['project_id' => $project->id, 'project_source' => 'manual']);

        $this->server->deliver('INBOX', FakeMailClient::message('a@example.test', 'me@example.test', 'Re: Frage', headers: ['In-Reply-To' => '<root@example.test>', 'References' => '<root@example.test>']));
        $this->sync();

        $reply = Mail::query()->where('subject', 'Re: Frage')->sole();
        $this->assertSame('root@example.test', $reply->thread_key);
        $this->assertSame($project->id, $reply->project_id);
    }

    public function test_flags_and_archiving_done_in_another_client_are_taken_over(): void
    {
        $readUid = $this->server->deliver('INBOX', FakeMailClient::message('a@example.test', 'me@example.test', 'Gelesen woanders', messageId: 'read@example.test'));
        $this->server->deliver('INBOX', FakeMailClient::message('a@example.test', 'me@example.test', 'Archiviert woanders', messageId: 'moved@example.test'));
        $this->sync();
        $this->assertSame(2, Mail::query()->where('is_read', false)->count());

        $this->server->setSeen('INBOX', [$readUid], true);
        $this->server->move('INBOX', $this->server->uidsForMessageId('INBOX', 'moved@example.test'), 'Archive');
        $this->sync();

        $this->assertTrue(Mail::query()->where('message_id', 'read@example.test')->value('is_read'));
        $moved = Mail::query()->where('message_id', 'moved@example.test')->sole();
        $this->assertTrue($moved->is_archived);
        $this->assertSame('Archive', $moved->folder->name);
        $this->assertSame(2, Mail::query()->count());
    }

    public function test_a_changed_uidvalidity_does_not_duplicate_mail(): void
    {
        $this->server->deliver('INBOX', FakeMailClient::message('a@example.test', 'me@example.test', 'Eins'));
        $this->server->deliver('INBOX', FakeMailClient::message('a@example.test', 'me@example.test', 'Zwei'));
        $this->sync();

        $this->server->renumber('INBOX');
        $this->sync();

        $this->assertSame(2, Mail::query()->count());
        $this->assertSame(2, Mail::query()->whereNotNull('uid')->count());
    }

    public function test_connection_errors_are_stored_on_the_mailbox(): void
    {
        $this->server->failing = true;

        $this->assertSame(0, $this->sync());
        $this->assertStringContainsString('nicht erreichbar', (string) $this->mailbox->refresh()->last_error);

        $this->server->failing = false;
        $this->sync();
        $this->assertNull($this->mailbox->refresh()->last_error);
    }

    public function test_attachments_are_stored_and_sent_mail_counts_as_outgoing(): void
    {
        Storage::fake('local');
        $raw = implode("\r\n", [
            'From: a@example.test',
            'To: me@example.test',
            'Subject: Rechnung',
            'Message-ID: <att@example.test>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="x"',
            '',
            '--x',
            'Content-Type: text/plain; charset=utf-8',
            '',
            'Anbei die Rechnung.',
            '--x',
            'Content-Type: application/pdf; name="rechnung.pdf"',
            'Content-Disposition: attachment; filename="rechnung.pdf"',
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode('%PDF-1.4 test'),
            '--x--',
            '',
        ]);
        $this->server->deliver('INBOX', $raw);
        $this->server->deliver('Sent', FakeMailClient::message('me@example.test', 'b@example.test', 'Gesendet'));
        $this->sync();

        $mail = Mail::query()->where('subject', 'Rechnung')->sole();
        $this->assertTrue($mail->has_attachments);
        $attachment = $mail->attachments()->sole();
        $this->assertSame('rechnung.pdf', $attachment->filename);
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertSame('Anbei die Rechnung.', $mail->snippet);

        $sent = Mail::query()->where('subject', 'Gesendet')->sole();
        $this->assertSame('out', $sent->direction);
        $this->assertTrue($sent->is_read);
    }
}
