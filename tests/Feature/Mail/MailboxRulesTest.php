<?php

namespace Tests\Feature\Mail;

use App\Actions\Mail\SyncMailbox;
use App\Models\Mail;
use App\Models\Mailbox;
use App\Models\MailboxRule;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fakes\FakeMailClient;
use Tests\TestCase;

class MailboxRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Mailbox $mailbox;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->workspaceUser();
        $this->mailbox = Mailbox::factory()->create(['user_id' => $this->user->id, 'imap_host' => 'imap.example.test', 'imap_username' => 'me@example.test']);
        $this->project = Project::factory()->create(['user_id' => $this->user->id, 'name' => 'Foo']);
    }

    private function url(string $suffix = ''): string
    {
        return "/settings/mailboxes/{$this->mailbox->id}/rules{$suffix}";
    }

    public function test_rules_are_created_updated_listed_and_deleted(): void
    {
        $this->actingAs($this->user)->post($this->url(), ['field' => 'from', 'pattern' => ' Foo@Bar.de ', 'project_id' => $this->project->id])->assertSessionHasNoErrors();
        $rule = MailboxRule::query()->sole();
        $this->assertSame('foo@bar.de', $rule->pattern);

        $this->actingAs($this->user)->patch($this->url("/{$rule->id}"), ['field' => 'to', 'pattern' => '*@bar.de'])->assertSessionHasNoErrors();
        $this->assertSame(['to', '*@bar.de'], [$rule->refresh()->field, $rule->pattern]);

        $this->actingAs($this->user)->get($this->url())->assertInertia(fn (Assert $page) => $page->component('settings/mailbox-rules')->has('rules', 1));

        $this->actingAs($this->user)->delete($this->url("/{$rule->id}"))->assertRedirect();
        $this->assertModelMissing($rule);
    }

    public function test_invalid_patterns_and_foreign_projects_are_rejected(): void
    {
        $foreign = Project::factory()->create();

        $this->actingAs($this->user)->post($this->url(), ['field' => 'from', 'pattern' => 'keine adresse', 'project_id' => $this->project->id])->assertSessionHasErrors('pattern');
        $this->actingAs($this->user)->post($this->url(), ['field' => 'from', 'pattern' => 'foo@*.de', 'project_id' => $this->project->id])->assertSessionHasErrors('pattern');
        $this->actingAs($this->user)->post($this->url(), ['field' => 'from', 'pattern' => 'foo@bar.de', 'project_id' => $foreign->id])->assertSessionHasErrors('project_id');
        $this->assertSame(0, MailboxRule::query()->count());

        $this->actingAs(User::factory()->create())->get($this->url())->assertNotFound();
    }

    public function test_rules_can_be_reordered(): void
    {
        $rules = collect([1, 2, 3])->map(fn (int $position) => MailboxRule::factory()->create(['mailbox_id' => $this->mailbox->id, 'project_id' => $this->project->id, 'position' => $position]));

        $this->actingAs($this->user)->post($this->url("/{$rules[2]->id}/move"), ['before' => $rules[0]->id])->assertRedirect();

        $this->assertSame([$rules[2]->id, $rules[0]->id, $rules[1]->id], $this->mailbox->rules()->pluck('id')->all());
    }

    public function test_sync_uses_rules_and_applying_leaves_manual_mails_alone(): void
    {
        [$clients] = $this->fakeMail();
        $server = $clients->for('imap.example.test', 'me@example.test');
        $server->deliver('INBOX', FakeMailClient::message('foo@bar.de', 'me@example.test', 'Erste'));
        $server->deliver('INBOX', FakeMailClient::message('foo@bar.de', 'me@example.test', 'Zweite'));
        app(SyncMailbox::class)->handle($this->mailbox);
        $this->assertSame(2, Mail::query()->whereNull('project_id')->count());

        $manual = Project::factory()->create(['user_id' => $this->user->id]);
        $handPicked = Mail::query()->where('subject', 'Zweite')->sole();
        $handPicked->forceFill(['project_id' => $manual->id, 'project_source' => 'manual'])->save();

        $this->actingAs($this->user)->post($this->url(), ['field' => 'from', 'pattern' => '*@bar.de', 'project_id' => $this->project->id]);
        $this->actingAs($this->user)->post($this->url('/apply'))->assertRedirect();

        $this->assertSame($this->project->id, Mail::query()->where('subject', 'Erste')->value('project_id'));
        $this->assertSame($manual->id, $handPicked->refresh()->project_id);

        $server->deliver('INBOX', FakeMailClient::message('neu@bar.de', 'me@example.test', 'Dritte'));
        app(SyncMailbox::class)->handle($this->mailbox);
        $this->assertSame(['project_id' => $this->project->id, 'project_source' => 'rule'], Mail::query()->where('subject', 'Dritte')->first(['project_id', 'project_source'])->only('project_id', 'project_source'));
    }
}
