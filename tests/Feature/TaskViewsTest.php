<?php

namespace Tests\Feature;

use App\Models\Doc;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TaskViewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_shows_open_tasks_without_project(): void
    {
        $user = $this->workspaceUser();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $inbox = Task::factory()->create(['user_id' => $user->id]);
        Task::factory()->inProject($project)->create();
        Task::factory()->done()->create(['user_id' => $user->id]);

        $this->actingAs($user)->get('/tasks/inbox')
            ->assertInertia(fn (Assert $page) => $page->component('tasks/index')->has('tasks', 1)->where('tasks.0.id', $inbox->id));
    }

    public function test_today_shows_overdue_and_due_today(): void
    {
        Carbon::setTestNow('2026-12-08 12:00:00');
        $user = $this->workspaceUser();
        Task::factory()->due('2026-12-01')->create(['user_id' => $user->id]);
        Task::factory()->due('2026-12-08')->create(['user_id' => $user->id]);
        Task::factory()->due('2026-12-09')->create(['user_id' => $user->id]);

        $this->actingAs($user)->get('/tasks/today')->assertInertia(fn (Assert $page) => $page->has('tasks', 2));
        $this->actingAs($user)->get('/tasks/upcoming')->assertInertia(fn (Assert $page) => $page->has('tasks', 2));
    }

    public function test_today_follows_the_configured_timezone(): void
    {
        config(['app.timezone' => 'Europe/Berlin']);
        date_default_timezone_set('Europe/Berlin');
        Carbon::setTestNow(Carbon::parse('2026-12-08 23:30:00', 'UTC'));
        $user = $this->workspaceUser();
        $dueTomorrowInUtc = Task::factory()->due('2026-12-09')->create(['user_id' => $user->id]);

        $this->actingAs($user)->get('/tasks/today')
            ->assertInertia(fn (Assert $page) => $page->has('tasks', 1)->where('tasks.0.id', $dueTomorrowInUtc->id));

        date_default_timezone_set('UTC');
    }

    public function test_the_open_task_resolves_mentions_from_description_and_comments(): void
    {
        $user = $this->workspaceUser();
        $mentionedInDescription = Task::factory()->create(['user_id' => $user->id, 'title' => 'Vorher erledigen']);
        $mentionedInComment = Doc::factory()->create(['user_id' => $user->id, 'title' => 'Protokoll']);
        $task = Task::factory()->create(['user_id' => $user->id, 'description' => "[[task:{$mentionedInDescription->id}]]"]);
        $task->comments()->create(['user_id' => $user->id, 'body' => "Siehe [[doc:{$mentionedInComment->id}]]", 'actor_type' => 'user', 'actor_name' => $user->name]);

        $this->actingAs($user)->get("/tasks/all?open={$task->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where("openTask.mentions.task:{$mentionedInDescription->id}.title", 'Vorher erledigen')
                ->where("openTask.mentions.doc:{$mentionedInComment->id}.title", 'Protokoll'));
    }

    public function test_filters_and_the_open_task_come_from_the_url(): void
    {
        $user = $this->workspaceUser();
        $urgent = Task::factory()->create(['user_id' => $user->id, 'priority' => 'urgent']);
        Task::factory()->create(['user_id' => $user->id, 'priority' => 'low']);

        $this->actingAs($user)->get("/tasks/all?priority=urgent&open={$urgent->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->has('tasks', 1)
                ->where('filters.priority', 'urgent')
                ->where('openTask.task.id', $urgent->id));
    }

    public function test_the_board_includes_recently_closed_tasks(): void
    {
        $user = $this->workspaceUser();
        Task::factory()->create(['user_id' => $user->id]);
        Task::factory()->done()->create(['user_id' => $user->id]);

        $this->actingAs($user)->get('/tasks/all?layout=board')->assertInertia(fn (Assert $page) => $page->where('layout', 'board')->has('tasks', 2));
    }

    public function test_the_layout_follows_the_user_setting_then_the_project_then_the_url(): void
    {
        $user = $this->workspaceUser();
        $user->forceFill(['task_layout' => 'board'])->save();
        $listProject = Project::factory()->create(['user_id' => $user->id, 'task_layout' => 'list']);
        $inheritingProject = Project::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->get('/tasks/all')->assertInertia(fn (Assert $page) => $page->where('layout', 'board'));
        $this->actingAs($user)->get("/projects/{$inheritingProject->id}/tasks")->assertInertia(fn (Assert $page) => $page->where('layout', 'board'));
        $this->actingAs($user)->get("/projects/{$listProject->id}/tasks")->assertInertia(fn (Assert $page) => $page->where('layout', 'list'));
        $this->actingAs($user)->get("/projects/{$listProject->id}/tasks?layout=board")->assertInertia(fn (Assert $page) => $page->where('layout', 'board'));
        $this->actingAs($user)->get('/tasks/all?layout=list')->assertInertia(fn (Assert $page) => $page->where('layout', 'list'));
    }

    public function test_the_task_layout_preference_is_validated_and_saved(): void
    {
        $user = $this->workspaceUser();

        $this->put('/settings/preferences', ['task_layout' => 'board'])->assertRedirect('/login');
        $this->actingAs($user)->put('/settings/preferences', ['task_layout' => 'table'])->assertSessionHasErrors('task_layout');
        $this->actingAs($user)->put('/settings/preferences', ['task_layout' => 'board'])->assertRedirect();

        $this->assertSame('board', $user->refresh()->task_layout);
    }

    public function test_search_finds_tasks_by_title_with_their_project_path(): void
    {
        $user = $this->workspaceUser();
        $project = Project::factory()->create(['user_id' => $user->id, 'name' => 'Finanzen']);
        $task = Task::factory()->inProject($project)->create(['title' => 'Steuerbescheinigung holen']);

        $this->actingAs($user)->getJson('/entities/search?q=steuer')
            ->assertJsonPath('results.0.id', $task->id)
            ->assertJsonPath('results.0.subtitle', 'Finanzen');
        $this->actingAs($user)->getJson('/entities/search?q=TSK-1')->assertJsonCount(0, 'results');
    }

    public function test_the_overview_summarises_the_day(): void
    {
        Carbon::setTestNow('2026-12-08 08:00:00');
        $user = $this->workspaceUser();
        Task::factory()->due('2026-12-08')->create(['user_id' => $user->id]);
        Task::factory()->due('2026-12-01')->create(['user_id' => $user->id]);

        $this->actingAs($user)->get('/')->assertInertia(fn (Assert $page) => $page
            ->component('home')
            ->where('dashboard.dueTodayCount', 1)
            ->where('dashboard.overdueCount', 1)
            ->has('dashboard.due', 2));
    }
}
