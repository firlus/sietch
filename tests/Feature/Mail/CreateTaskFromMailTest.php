<?php

namespace Tests\Feature\Mail;

use App\Enums\LinkKind;
use App\Mcp\Servers\SietchServer;
use App\Mcp\Tools\Links\DeleteLinkTool;
use App\Mcp\Tools\Mails\CreateTaskFromMailTool;
use App\Models\Link;
use App\Models\Mail;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CreateTaskFromMailTest extends TestCase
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

    public function test_a_task_from_a_mail_is_linked_and_lands_in_the_mails_project(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);
        $mail = Mail::factory()->create(['mailbox_id' => $this->mailbox->id, 'subject' => 'Re: AW: Angebot prüfen', 'project_id' => $project->id, 'text_body' => 'Bitte bis Freitag prüfen.', 'is_archived' => true]);

        $this->actingAs($this->user)->post("/mails/{$mail->id}/task")->assertSessionHas('inertia.flash_data.created');

        $task = Task::query()->sole();
        $this->assertSame(['Angebot prüfen', $project->id], [$task->title, $task->project_id]);
        $this->assertStringStartsWith("[[mail:{$mail->id}]]\n\n> Bitte bis Freitag prüfen.", $task->description);
        $this->assertTrue(Link::query()->where('kind', LinkKind::CreatedFrom)->where('source_id', $task->id)->where('target_id', $mail->id)->exists());
        $this->assertContains('created_from', collect($task->linkedEntities($this->user))->firstWhere('id', $mail->id)['kinds']);
        $this->assertContains('created_from', collect($mail->linkedEntities($this->user))->firstWhere('id', $task->id)['kinds']);

        $this->actingAs($this->user)->get("/mail?open={$mail->id}")->assertInertia(fn (Assert $page) => $page->where('openThread.tasks.0.title', 'Angebot prüfen'));
    }

    public function test_without_a_project_the_task_goes_to_the_inbox_and_the_title_falls_back(): void
    {
        $mail = Mail::factory()->create(['mailbox_id' => $this->mailbox->id, 'subject' => 'Re:', 'from_name' => 'Anna']);

        $this->actingAs($this->user)->post("/mails/{$mail->id}/task")->assertRedirect();

        $this->assertSame(['Mail von Anna', null], [Task::query()->value('title'), Task::query()->value('project_id')]);
        $this->actingAs(User::factory()->create())->post("/mails/{$mail->id}/task")->assertNotFound();
    }

    public function test_agents_create_tasks_from_mails_and_can_remove_the_link(): void
    {
        $mail = Mail::factory()->create(['mailbox_id' => $this->mailbox->id, 'subject' => 'Rechnung']);
        Project::factory()->create(['user_id' => $this->user->id, 'name' => 'Finanzen']);

        SietchServer::actingAs($this->user)->tool(CreateTaskFromMailTool::class, ['mail' => $mail->id, 'project' => 'Finanzen', 'priority' => 'high', 'description_append' => 'Bis Monatsende.'])->assertOk()->assertSee('Rechnung')->assertSee('Finanzen');
        $task = Task::query()->sole();
        $this->assertSame('high', $task->priority->value);
        $this->assertStringEndsWith('Bis Monatsende.', $task->description);

        SietchServer::actingAs($this->user)->tool(DeleteLinkTool::class, ['from' => "task:{$task->id}", 'to' => "mail:{$mail->id}"])->assertOk();
        $this->assertFalse(Link::query()->where('kind', LinkKind::CreatedFrom)->exists());
    }
}
