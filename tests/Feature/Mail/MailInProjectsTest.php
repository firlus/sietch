<?php

namespace Tests\Feature\Mail;

use App\Models\Mail;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\User;
use App\Support\InboxSections;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MailInProjectsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Mailbox $mailbox;

    private Project $project;

    private Project $child;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->workspaceUser();
        $this->mailbox = Mailbox::factory()->create(['user_id' => $this->user->id]);
        $this->project = Project::factory()->create(['user_id' => $this->user->id]);
        $this->child = Project::factory()->create(['user_id' => $this->user->id, 'parent_id' => $this->project->id]);
    }

    private function mail(array $attributes = []): Mail
    {
        return Mail::factory()->create(['mailbox_id' => $this->mailbox->id, ...$attributes]);
    }

    public function test_the_project_overview_counts_mails_of_subprojects(): void
    {
        $this->mail(['project_id' => $this->project->id, 'is_read' => true]);
        $this->mail(['project_id' => $this->child->id, 'is_read' => false]);
        $this->mail(['is_read' => false]);

        $this->actingAs($this->user)->get("/projects/{$this->project->id}")->assertInertia(fn (Assert $page) => $page
            ->where('overview.sections.2.type', 'mail')
            ->where('overview.sections.2.total', 2)
            ->where('overview.sections.2.unread', 1)
            ->has('overview.sections.2.items', 2));

        $empty = Project::factory()->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user)->get("/projects/{$empty->id}")->assertInertia(fn (Assert $page) => $page->has('overview.sections', 2));
    }

    public function test_the_project_mail_tab_filters_by_project(): void
    {
        $this->mail(['subject' => 'Projekt', 'project_id' => $this->child->id]);
        $this->mail(['subject' => 'Eingang']);

        $this->actingAs($this->user)->get("/projects/{$this->project->id}/mail")->assertInertia(fn (Assert $page) => $page
            ->component('mail/index')
            ->where('view', 'project')
            ->where('project.id', $this->project->id)
            ->has('threads.data', 1)
            ->where('threads.data.0.subject', 'Projekt'));

        $this->actingAs(User::factory()->create())->get("/projects/{$this->project->id}/mail")->assertNotFound();
    }

    public function test_the_inbox_lists_unassigned_waiting_conversations(): void
    {
        $this->mail(['subject' => 'Wartet', 'thread_key' => 'a']);
        $this->mail(['subject' => 'Re: Wartet', 'thread_key' => 'a']);
        $this->mail(['subject' => 'Archiviert', 'is_archived' => true]);
        $this->mail(['subject' => 'Zugeordnet', 'project_id' => $this->project->id]);
        $this->mail(['subject' => 'Gesendet', 'direction' => 'out']);

        $this->assertSame(1, InboxSections::counts($this->user)['mail']);
        $this->actingAs($this->user)->get('/inbox')->assertInertia(fn (Assert $page) => $page
            ->where('sections.2.type', 'mail')
            ->has('sections.2.items', 1)
            ->where('sections.2.items.0.count', 2));
    }

    public function test_the_overview_shows_unread_mails(): void
    {
        $this->mail(['subject' => 'Neu', 'is_read' => false]);
        $this->mail(['subject' => 'Gelesen', 'is_read' => true]);

        $this->actingAs($this->user)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.unreadMailCount', 1)
            ->has('dashboard.unreadMails', 1)
            ->where('dashboard.unreadMails.0.subject', 'Neu')
            ->where('dashboard.inbox.mail', 2));
    }
}
