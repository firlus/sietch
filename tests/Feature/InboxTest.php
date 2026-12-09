<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InboxTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->workspaceUser();
    }

    public function test_inbox_lists_everything_without_a_project_per_type(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);
        $task = Task::factory()->create(['user_id' => $this->user->id, 'title' => 'Eingangsaufgabe']);
        Task::factory()->create(['user_id' => $this->user->id, 'status' => TaskStatus::Done->value]);
        Task::factory()->create(['user_id' => $this->user->id, 'project_id' => $project->id]);
        Task::factory()->create(['user_id' => $this->user->id, 'parent_id' => $task->id]);
        Task::factory()->create();
        $folder = DocFolder::factory()->create(['user_id' => $this->user->id]);
        Doc::factory()->inFolder($folder)->create();
        $doc = Doc::factory()->create(['user_id' => $this->user->id]);
        Doc::factory()->inProject($project)->create();
        Doc::factory()->create();

        $this->actingAs($this->user)->get('/inbox')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('inbox/index')
                ->has('sections', 3)
                ->where('sections.0.type', 'task')
                ->has('sections.0.items', 1)
                ->where('sections.0.items.0.id', $task->id)
                ->where('sections.1.type', 'doc')
                ->has('sections.1.folders', 1)
                ->where('sections.1.folders.0.id', $folder->id)
                ->where('sections.1.folders.0.doc_count', 1)
                ->has('sections.1.items', 1)
                ->where('sections.1.items.0.id', $doc->id)
                ->where('inboxCount', 3)
                ->where('openTask', null));
    }

    public function test_inbox_opens_a_task_next_to_the_list(): void
    {
        $task = Task::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->get("/inbox?open={$task->id}")
            ->assertInertia(fn (Assert $page) => $page->where('openTask.task.id', $task->id));
    }

    public function test_home_counts_the_inbox_per_type(): void
    {
        Task::factory()->count(2)->create(['user_id' => $this->user->id]);
        Doc::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->get('/')
            ->assertInertia(fn (Assert $page) => $page
                ->where('dashboard.inbox.task', 2)
                ->where('dashboard.inbox.doc', 1));
    }

    public function test_guests_are_redirected(): void
    {
        $this->get('/inbox')->assertRedirect('/login');
    }
}
