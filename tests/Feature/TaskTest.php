<?php

namespace Tests\Feature;

use App\Actions\Tasks\CreateTask;
use App\Actions\Tasks\DeleteTask;
use App\Actions\Tasks\RestoreTask;
use App\Actions\Tasks\UpdateTask;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_tasks_get_sequential_keys_per_user(): void
    {
        $user = $this->workspaceUser();
        $create = app(CreateTask::class);

        $first = $create->handle($this->actorFor($user), ['title' => 'Erste']);
        $second = $create->handle($this->actorFor($user), ['title' => 'Zweite']);
        $other = $create->handle($this->actorFor($this->workspaceUser()), ['title' => 'Fremd']);

        $this->assertSame('TSK-1', $first->key);
        $this->assertSame('TSK-2', $second->key);
        $this->assertSame('TSK-1', $other->key);
        $this->assertSame('created', $first->activities()->sole()->event);
    }

    public function test_a_task_can_be_created_over_http_with_all_properties(): void
    {
        $user = $this->workspaceUser();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $tag = Tag::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post('/tasks', [
            'title' => 'Steuererklärung abgeben',
            'description' => "## Belege\n- Bank",
            'status' => 'progress',
            'priority' => 'high',
            'project_id' => $project->id,
            'due_date' => '2026-12-11',
            'due_time' => '09:30',
            'duration_minutes' => 90,
            'tag_ids' => [$tag->id],
        ])->assertRedirect();

        $task = Task::query()->sole();
        $this->assertSame(TaskStatus::InProgress, $task->status);
        $this->assertSame('2026-12-11', $task->due_date->format('Y-m-d'));
        $this->assertSame(90, $task->duration_minutes);
        $this->assertSame([$tag->id], $task->tags()->pluck('tags.id')->all());
    }

    public function test_completing_and_reopening_tracks_timestamps_and_history(): void
    {
        $user = $this->workspaceUser();
        $task = Task::factory()->create(['user_id' => $user->id]);
        $update = app(UpdateTask::class);

        $update->handle($this->actorFor($user), $task, ['status' => 'done']);
        $this->assertNotNull($task->refresh()->completed_at);
        $this->assertSame('completed', $task->activities()->latest('created_at')->first()->event);

        $update->handle($this->actorFor($user), $task, ['status' => 'todo']);
        $this->assertNull($task->refresh()->completed_at);
        $this->assertSame(['from' => 'done', 'to' => 'todo'], $task->activities()->where('event', 'updated')->sole()->changes['status']);
    }

    public function test_subtasks_follow_their_parent_into_another_project(): void
    {
        $user = $this->workspaceUser();
        $from = Project::factory()->create(['user_id' => $user->id]);
        $to = Project::factory()->create(['user_id' => $user->id]);
        $parent = Task::factory()->inProject($from)->create();
        $child = app(CreateTask::class)->handle($this->actorFor($user), ['title' => 'Unteraufgabe', 'parent_id' => $parent->id]);
        $grandchild = app(CreateTask::class)->handle($this->actorFor($user), ['title' => 'Unter-Unteraufgabe', 'parent_id' => $child->id]);

        $this->assertSame($from->id, $child->project_id);

        app(UpdateTask::class)->handle($this->actorFor($user), $parent, ['project_id' => $to->id]);

        $this->assertSame($to->id, $child->refresh()->project_id);
        $this->assertSame($to->id, $grandchild->refresh()->project_id);
    }

    public function test_a_task_cannot_become_a_subtask_of_its_own_subtask(): void
    {
        $user = $this->workspaceUser();
        $parent = Task::factory()->create(['user_id' => $user->id]);
        $child = Task::factory()->create(['user_id' => $user->id, 'parent_id' => $parent->id]);

        $this->expectException(ValidationException::class);
        app(UpdateTask::class)->handle($this->actorFor($user), $parent, ['parent_id' => $child->id]);
    }

    public function test_project_labels_only_fit_tasks_inside_that_project(): void
    {
        $user = $this->workspaceUser();
        $home = Project::factory()->create(['user_id' => $user->id]);
        $sub = Project::factory()->childOf($home)->create();
        $other = Project::factory()->create(['user_id' => $user->id]);
        $homeTag = Tag::factory()->forProject($home)->create();
        $global = Tag::factory()->create(['user_id' => $user->id]);

        $inside = Task::factory()->inProject($sub)->create();
        app(UpdateTask::class)->handle($this->actorFor($user), $inside, ['tag_ids' => [$homeTag->id, $global->id]]);
        $this->assertCount(2, $inside->tags()->get());

        app(UpdateTask::class)->handle($this->actorFor($user), $inside, ['project_id' => $other->id]);
        $this->assertSame([$global->id], $inside->tags()->pluck('tags.id')->all());

        $this->expectException(ValidationException::class);
        app(UpdateTask::class)->handle($this->actorFor($user), $inside, ['tag_ids' => [$homeTag->id]]);
    }

    public function test_deleting_moves_task_and_subtasks_to_the_trash_and_restore_brings_them_back(): void
    {
        $user = $this->workspaceUser();
        $task = Task::factory()->create(['user_id' => $user->id]);
        $subtask = Task::factory()->create(['user_id' => $user->id, 'parent_id' => $task->id]);

        app(DeleteTask::class)->handle($this->actorFor($user), $task);
        $this->assertSoftDeleted($task);
        $this->assertSoftDeleted($subtask);

        app(RestoreTask::class)->handle($this->actorFor($user), Task::onlyTrashed()->findOrFail($task->id));
        $this->assertNotSoftDeleted($task);
        $this->assertNotSoftDeleted($subtask);
    }

    public function test_completing_a_recurring_task_moves_it_to_the_next_date_and_reopens_subtasks(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $user = $this->workspaceUser();
        $task = Task::factory()->create(['user_id' => $user->id, 'due_date' => '2026-12-07', 'recurrence_rule' => 'FREQ=WEEKLY;BYDAY=MO']);
        $subtask = Task::factory()->done()->create(['user_id' => $user->id, 'parent_id' => $task->id]);

        $result = app(UpdateTask::class)->handle($this->actorFor($user), $task, ['status' => 'done']);

        $task->refresh();
        $this->assertSame('2026-12-14', $result['next_due_date']);
        $this->assertSame(TaskStatus::Todo, $task->status);
        $this->assertSame('2026-12-14', $task->due_date->format('Y-m-d'));
        $this->assertSame(TaskStatus::Todo, $subtask->refresh()->status);
        $this->assertSame('completed_occurrence', $task->activities()->latest('created_at')->first()->event);
    }

    public function test_tasks_are_addressable_by_key_in_urls(): void
    {
        $user = $this->workspaceUser();
        $task = Task::factory()->create(['user_id' => $user->id, 'title' => 'Alt']);

        $this->actingAs($user)->patch("/tasks/{$task->key}", ['title' => 'Neu'])->assertRedirect();
        $this->assertSame('Neu', $task->refresh()->title);
    }

    public function test_other_users_tasks_cannot_be_changed(): void
    {
        $user = $this->workspaceUser();
        $foreign = Task::factory()->create();

        $this->actingAs($user)->patch("/tasks/{$foreign->id}", ['title' => 'Gekapert'])->assertNotFound();
        $this->actingAs($user)->delete("/tasks/{$foreign->id}")->assertNotFound();
        $this->actingAs($user)->patch('/tasks/bulk', ['ids' => [$foreign->id], 'changes' => ['status' => 'done']]);

        $this->assertSame(TaskStatus::Todo, $foreign->refresh()->status);
    }

    public function test_bulk_update_changes_all_selected_tasks(): void
    {
        $user = $this->workspaceUser();
        $tasks = Task::factory()->count(3)->create(['user_id' => $user->id]);

        $this->actingAs($user)->patch('/tasks/bulk', ['ids' => $tasks->pluck('id')->all(), 'changes' => ['priority' => 'urgent']])->assertRedirect();

        $this->assertSame(3, Task::query()->where('priority', 'urgent')->count());
    }

    public function test_comments_are_attributed_to_their_author(): void
    {
        $user = $this->workspaceUser();
        $task = Task::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post("/tasks/{$task->key}/comments", ['body' => 'Erledigt bis **Freitag**'])->assertRedirect();

        $comment = $task->comments()->sole();
        $this->assertSame($user->name, $comment->actor_name);
        $this->assertSame('user', $comment->actor_type->value);
    }
}
