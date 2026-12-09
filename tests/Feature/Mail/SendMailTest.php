<?php

namespace Tests\Feature\Mail;

use App\Actions\Mail\SyncMailbox;
use App\Jobs\SendMailJob;
use App\Mail\Client\MailClientFactory;
use App\Mail\Client\SmtpSender;
use App\Models\Mail;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Fakes\FakeMailClient;
use Tests\Fakes\FakeSmtpSender;
use Tests\TestCase;

class SendMailTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Mailbox $mailbox;

    private FakeMailClient $server;

    private FakeSmtpSender $smtp;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        [$clients, $this->smtp] = $this->fakeMail();
        $this->user = $this->workspaceUser();
        $this->mailbox = Mailbox::factory()->create(['user_id' => $this->user->id, 'name' => 'Michi', 'email' => 'me@example.test', 'imap_host' => 'imap.example.test', 'imap_username' => 'me@example.test']);
        $this->server = $clients->for('imap.example.test', 'me@example.test');
        app(SyncMailbox::class)->handle($this->mailbox);
    }

    private function received(string $subject = 'Frage', array $headers = [], string $from = 'Anna <anna@example.test>', string $to = 'me@example.test'): Mail
    {
        $this->server->deliver('INBOX', FakeMailClient::message($from, $to, $subject, "Erste Zeile\nZweite Zeile", headers: $headers));
        app(SyncMailbox::class)->handle($this->mailbox);

        return Mail::query()->where('subject', $subject)->latest('id')->firstOrFail();
    }

    public function test_a_new_mail_is_sent_filed_in_sent_and_not_duplicated_by_sync(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->post('/mails/send', [
            'mailbox_id' => $this->mailbox->id, 'to' => ['Bob@Example.test'], 'subject' => 'Hallo', 'body' => "**Fett**\n\nText", 'project_id' => $project->id,
            'files' => [UploadedFile::fake()->createWithContent('notiz.txt', 'Inhalt')],
        ])->assertSessionHasNoErrors();

        $mail = Mail::query()->where('direction', 'out')->sole();
        $this->assertSame(['sent', $project->id, 'manual'], [$mail->send_status, $mail->project_id, $mail->project_source]);
        $this->assertCount(1, $this->smtp->sent);
        $email = $this->smtp->sent[0]['message'];
        $this->assertSame('bob@example.test', $email->getTo()[0]->getAddress());
        $this->assertStringContainsString('<strong>Fett</strong>', $email->getHtmlBody());
        $this->assertSame("**Fett**\n\nText", $email->getTextBody());
        $this->assertSame('notiz.txt', $email->getAttachments()[0]->getFilename());
        $this->assertCount(1, $this->server->uidsIn('Sent'));

        app(SyncMailbox::class)->handle($this->mailbox);
        $this->assertSame(1, Mail::query()->where('direction', 'out')->count());
        $this->assertSame('sent', $mail->activities()->value('event'));
    }

    public function test_a_reply_threads_quotes_and_keeps_the_project(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);
        $source = $this->received('Re: Frage');
        $source->update(['project_id' => $project->id]);

        $draft = $this->actingAs($this->user)->getJson("/mails/{$source->id}/draft?mode=reply")->assertOk()->json();
        $this->assertSame(['anna@example.test'], $draft['to']);
        $this->assertSame('Re: Frage', $draft['subject']);
        $this->assertStringContainsString("schrieb Anna:\n> Erste Zeile\n> Zweite Zeile", $draft['body']);

        $this->actingAs($this->user)->post('/mails/send', [...$draft, 'body' => 'Danke!'.$draft['body']])->assertSessionHasNoErrors();

        $reply = Mail::query()->where('direction', 'out')->sole();
        $this->assertSame([$source->thread_key, $project->id, 'thread'], [$reply->thread_key, $reply->project_id, $reply->project_source]);
        $headers = $this->smtp->sent[0]['message']->getHeaders();
        $this->assertSame("<{$source->message_id}>", $headers->get('In-Reply-To')->getBodyAsString());
        $this->assertStringContainsString("<{$source->message_id}>", $headers->get('References')->getBodyAsString());
    }

    public function test_reply_all_leaves_out_the_own_address_and_forward_keeps_attachments(): void
    {
        $source = $this->received('Runde', ['Cc' => 'carl@example.test, me@example.test'], to: 'me@example.test, dora@example.test');

        $draft = $this->actingAs($this->user)->getJson("/mails/{$source->id}/draft?mode=reply-all")->json();
        $this->assertSame(['anna@example.test'], $draft['to']);
        $this->assertSame(['dora@example.test', 'carl@example.test'], $draft['cc']);

        $source->attachments()->create(['filename' => 'plan.pdf', 'mime_type' => 'application/pdf', 'size' => 4, 'inline' => false, 'path' => 'mail/x/plan']);
        Storage::disk('local')->put('mail/x/plan', '%PDF');
        $forward = $this->actingAs($this->user)->getJson("/mails/{$source->id}/draft?mode=forward")->json();
        $this->assertSame('Fwd: Runde', $forward['subject']);
        $this->actingAs($this->user)->post('/mails/send', [...$forward, 'to' => ['eve@example.test']])->assertSessionHasNoErrors();
        $this->assertSame('plan.pdf', $this->smtp->sent[0]['message']->getAttachments()[0]->getFilename());
    }

    public function test_sending_is_validated_and_limited_to_own_mailboxes(): void
    {
        $foreign = Mailbox::factory()->create();

        $this->actingAs($this->user)->post('/mails/send', ['mailbox_id' => $this->mailbox->id, 'to' => [], 'subject' => 'x'])->assertSessionHasErrors('to');
        $this->actingAs($this->user)->post('/mails/send', ['mailbox_id' => $this->mailbox->id, 'to' => ['keine adresse']])->assertSessionHasErrors('to.0');
        $this->actingAs($this->user)->post('/mails/send', ['mailbox_id' => $foreign->id, 'to' => ['bob@example.test']])->assertSessionHasErrors('mailbox_id');
        $this->assertSame(0, Mail::query()->where('direction', 'out')->count());
        $this->assertSame([], $this->smtp->sent);
    }

    public function test_undo_within_the_delay_prevents_sending(): void
    {
        Queue::fake();

        $this->actingAs($this->user)->post('/mails/send', ['mailbox_id' => $this->mailbox->id, 'to' => ['bob@example.test'], 'subject' => 'Doch nicht', 'body' => 'Text']);
        $mail = Mail::query()->where('direction', 'out')->sole();
        Queue::assertPushed(SendMailJob::class, fn (SendMailJob $job) => $job->mailId === $mail->id && $job->delay !== null);

        $this->actingAs($this->user)->delete("/mails/{$mail->id}/send")->assertSessionHas('inertia.flash_data.draft.subject', 'Doch nicht');
        $this->assertModelMissing($mail);

        (new SendMailJob($mail->id))->handle(app(SmtpSender::class), app(MailClientFactory::class));
        $this->assertSame([], $this->smtp->sent);
    }

    public function test_a_failed_send_is_kept_with_its_error(): void
    {
        $this->smtp->failing = true;

        $this->actingAs($this->user)->post('/mails/send', ['mailbox_id' => $this->mailbox->id, 'to' => ['bob@example.test'], 'subject' => 'Hallo']);

        $mail = Mail::query()->where('direction', 'out')->sole();
        $this->assertSame('failed', $mail->send_status);
        $this->assertStringContainsString('nicht erreichbar', $mail->send_error);

        $this->smtp->failing = false;
        $this->actingAs($this->user)->post("/mails/{$mail->id}/retry")->assertRedirect();
        $this->assertSame('sent', $mail->refresh()->send_status);
    }
}
