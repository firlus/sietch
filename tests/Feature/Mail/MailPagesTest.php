<?php

namespace Tests\Feature\Mail;

use App\Models\Mail;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MailPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Mailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->workspaceUser();
        $this->mailbox = Mailbox::factory()->create(['user_id' => $this->user->id]);
    }

    private function mail(array $attributes = []): Mail
    {
        return Mail::factory()->create(['mailbox_id' => $this->mailbox->id, ...$attributes]);
    }

    public function test_conversations_are_grouped_and_filtered_by_folder(): void
    {
        $this->mail(['thread_key' => 't1', 'subject' => 'Frage', 'date' => now()->subHours(3), 'is_read' => true]);
        $latest = $this->mail(['thread_key' => 't1', 'subject' => 'Re: Frage', 'date' => now()->subHour(), 'is_read' => false]);
        $this->mail(['thread_key' => 't1', 'subject' => 'Re: Frage', 'date' => now()->subHours(2), 'direction' => 'out']);
        $this->mail(['thread_key' => 't2', 'subject' => 'Alt', 'is_archived' => true]);
        $this->mail(['thread_key' => 't3', 'subject' => 'Gesendet', 'direction' => 'out']);

        $this->actingAs($this->user)->get('/mail')->assertInertia(fn (Assert $page) => $page
            ->component('mail/index')
            ->where('folder', 'inbox')
            ->has('threads.data', 1)
            ->where('threads.data.0.id', $latest->id)
            ->where('threads.data.0.count', 2)
            ->where('threads.data.0.unread', true));

        $this->actingAs($this->user)->get('/mail?folder=archive')->assertInertia(fn (Assert $page) => $page->has('threads.data', 1)->where('threads.data.0.subject', 'Alt'));
        $this->actingAs($this->user)->get('/mail?folder=sent')->assertInertia(fn (Assert $page) => $page->has('threads.data', 2));
    }

    public function test_the_mail_inbox_and_mailbox_views(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);
        $other = Mailbox::factory()->create(['user_id' => $this->user->id]);
        $this->mail(['subject' => 'Ohne Projekt']);
        $this->mail(['subject' => 'Im Projekt', 'project_id' => $project->id]);
        Mail::factory()->create(['mailbox_id' => $other->id, 'subject' => 'Anderes Postfach']);

        $this->actingAs($this->user)->get('/mail/inbox')->assertInertia(fn (Assert $page) => $page->where('view', 'inbox')->has('threads.data', 2));
        $this->actingAs($this->user)->get("/mail/mailboxes/{$this->mailbox->id}")->assertInertia(fn (Assert $page) => $page->where('mailbox.id', $this->mailbox->id)->has('threads.data', 2));
        $this->actingAs(User::factory()->create())->get("/mail/mailboxes/{$this->mailbox->id}")->assertNotFound();
    }

    public function test_open_returns_the_conversation_with_sanitized_html(): void
    {
        $first = $this->mail(['thread_key' => 't1', 'date' => now()->subDay(), 'html_body' => '<p onclick="x()">Hallo</p><script>alert(1)</script><a href="javascript:evil()">x</a>']);
        $reply = $this->mail(['thread_key' => 't1', 'date' => now(), 'direction' => 'out']);

        $this->actingAs($this->user)->get("/mail?open={$first->id}")->assertInertia(fn (Assert $page) => $page
            ->where('openThread.mail.id', $first->id)
            ->has('openThread.messages', 2)
            ->where('openThread.messages.1.id', $reply->id)
            ->where('openThread.messages.0.html', fn (string $html) => ! str_contains($html, 'script') && ! str_contains($html, 'onclick') && ! str_contains($html, 'javascript:')));

        $foreign = Mail::factory()->create();
        $this->actingAs($this->user)->get("/mail?open={$foreign->id}")->assertInertia(fn (Assert $page) => $page->where('openThread', null));
    }

    public function test_the_list_needs_a_constant_number_of_queries(): void
    {
        $count = function (int $threads): int {
            Mail::query()->forceDelete();
            foreach (range(1, $threads) as $index) {
                $this->mail(['thread_key' => "t{$index}"]);
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/mail')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->assertSame($count(5), $count(50));
    }

    public function test_more_conversations_load_with_a_higher_limit(): void
    {
        foreach (range(1, 52) as $index) {
            $this->mail(['thread_key' => "t{$index}"]);
        }

        $this->actingAs($this->user)->get('/mail')->assertInertia(fn (Assert $page) => $page->has('threads.data', 50)->where('threads.has_more', true));
        $this->actingAs($this->user)->get('/mail?limit=100')->assertInertia(fn (Assert $page) => $page->has('threads.data', 52)->where('threads.has_more', false));
    }
}
