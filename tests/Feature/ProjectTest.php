<?php

namespace Tests\Feature;

use App\Actions\Projects\CreateProject;
use App\Actions\Projects\DeleteProject;
use App\Actions\Projects\MoveProject;
use App\Models\Doc;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    public function test_projects_nest_without_limit_and_entities_count_towards_every_ancestor(): void
    {
        $user = $this->workspaceUser();
        $actor = $this->actorFor($user);
        $create = app(CreateProject::class);

        $work = $create->handle($actor, ['name' => 'Arbeit', 'emoji' => '💼', 'color' => '#3b82f6']);
        $sietch = $create->handle($actor, ['name' => 'Sietch', 'parent_id' => $work->id]);
        $release = $create->handle($actor, ['name' => 'Release', 'parent_id' => $sietch->id]);

        $task = Task::factory()->inProject($release)->create();
        $elsewhere = Task::factory()->create(['user_id' => $user->id]);

        $this->assertSame([$release->id, $sietch->id, $work->id], $release->lineageIds());
        $this->assertTrue(Task::query()->inProject($work)->whereKey($task->id)->exists());
        $this->assertTrue(Task::query()->inProject($sietch)->whereKey($task->id)->exists());
        $this->assertFalse(Task::query()->inProject($work, includeDescendants: false)->whereKey($task->id)->exists());
        $this->assertFalse(Task::query()->inProject($work)->whereKey($elsewhere->id)->exists());
        $this->assertSame('💼', $work->emoji);
        $this->assertSame('#3b82f6', $work->color);
    }

    public function test_colors_must_be_a_palette_color_or_hex(): void
    {
        $user = $this->workspaceUser();

        $this->expectException(ValidationException::class);
        app(CreateProject::class)->handle($this->actorFor($user), ['name' => 'Bunt', 'color' => 'rainbow']);
    }

    public function test_moving_a_project_relinks_its_whole_subtree(): void
    {
        $user = $this->workspaceUser();
        $actor = $this->actorFor($user);
        $a = Project::factory()->create(['user_id' => $user->id]);
        $b = Project::factory()->create(['user_id' => $user->id]);
        $child = Project::factory()->childOf($a)->create();
        $grandchild = Project::factory()->childOf($child)->create();
        $task = Task::factory()->inProject($grandchild)->create();

        app(MoveProject::class)->handle($actor, $child, $b->id);

        $this->assertSame([$grandchild->id, $child->id, $b->id], $grandchild->lineageIds());
        $this->assertTrue(Task::query()->inProject($b)->whereKey($task->id)->exists());
        $this->assertFalse(Task::query()->inProject($a)->whereKey($task->id)->exists());
    }

    public function test_a_project_cannot_move_into_its_own_subtree(): void
    {
        $user = $this->workspaceUser();
        $parent = Project::factory()->create(['user_id' => $user->id]);
        $child = Project::factory()->childOf($parent)->create();

        $this->expectException(ValidationException::class);
        app(MoveProject::class)->handle($this->actorFor($user), $parent, $child->id);
    }

    public function test_deleting_with_lift_keeps_the_contents(): void
    {
        $user = $this->workspaceUser();
        $parent = Project::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->childOf($parent)->create();
        $child = Project::factory()->childOf($project)->create();
        $task = Task::factory()->inProject($project)->create();
        $tag = Tag::factory()->forProject($project)->create();

        app(DeleteProject::class)->handle($this->actorFor($user), $project, DeleteProject::MODE_LIFT);

        $this->assertSoftDeleted($project);
        $this->assertSame($parent->id, $child->refresh()->parent_id);
        $this->assertSame($parent->id, $task->refresh()->project_id);
        $this->assertSame($parent->id, $tag->refresh()->project_id);
        $this->assertSame([$child->id, $parent->id], $child->lineageIds());
    }

    public function test_deleting_with_cascade_trashes_everything_inside(): void
    {
        $user = $this->workspaceUser();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $child = Project::factory()->childOf($project)->create();
        $task = Task::factory()->inProject($child)->create();

        app(DeleteProject::class)->handle($this->actorFor($user), $project, DeleteProject::MODE_CASCADE);

        $this->assertSoftDeleted($project);
        $this->assertSoftDeleted($child);
        $this->assertSoftDeleted($task);
    }

    public function test_projects_of_other_users_are_invisible(): void
    {
        $user = $this->workspaceUser();
        $foreign = Project::factory()->create();

        $this->actingAs($user)->get("/projects/{$foreign->id}")->assertNotFound();
        $this->actingAs($user)->patch("/projects/{$foreign->id}", ['name' => 'Mine'])->assertNotFound();
        $this->actingAs($user)->post('/projects', ['name' => 'Kind', 'parent_id' => $foreign->id])->assertSessionHasErrors('parent_id');
    }

    public function test_the_project_overview_shows_tasks_of_all_subprojects(): void
    {
        $user = $this->workspaceUser();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $child = Project::factory()->childOf($project)->create();
        Task::factory()->inProject($project)->create();
        Task::factory()->inProject($child)->create();

        $this->actingAs($user)->get("/projects/{$project->id}")
            ->assertInertia(fn ($page) => $page
                ->component('projects/show')
                ->where('project.id', $project->id)
                ->missing('tasks')
                ->where('overview.sections.0.open', 2)
                ->has('overview.subprojects', 1)
                ->where('openTask', null));
    }

    public function test_the_project_overview_opens_a_task_in_the_detail_panel(): void
    {
        $user = $this->workspaceUser();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->inProject($project)->create();

        $this->actingAs($user)->get("/projects/{$project->id}?open={$task->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('projects/show')
                ->missing('tasks')
                ->where('openTask.task.id', $task->id));
    }

    public function test_the_overview_has_a_docs_section_including_subprojects(): void
    {
        $user = $this->workspaceUser();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $child = Project::factory()->childOf($project)->create();
        $doc = Doc::factory()->inProject($child)->create();

        $this->actingAs($user)->get("/projects/{$project->id}")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('overview.sections.1.type', 'doc')
                ->where('overview.sections.1.count', 1)
                ->where('overview.sections.1.items.0.id', $doc->id));
    }
}
