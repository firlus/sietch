<?php

namespace Tests\Feature;

use App\Actions\Comments\AddComment;
use App\Actions\Comments\DeleteComment;
use App\Actions\Docs\CreateDoc;
use App\Actions\Tasks\CreateTask;
use App\Actions\Tasks\UpdateTask;
use App\Enums\LinkKind;
use App\Events\EntityChanged;
use App\Models\Doc;
use App\Models\Link;
use App\Models\Task;
use App\Models\User;
use App\Support\Actor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MentionSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Actor $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->workspaceUser();
        $this->actor = Actor::user($this->user);
    }

    public function test_task_titles_are_normalized_and_linked_but_old_keys_are_not(): void
    {
        $target = Task::factory()->create(['user_id' => $this->user->id, 'title' => 'Belege sammeln']);

        $task = app(CreateTask::class)->handle($this->actor, ['title' => 'A', 'description' => 'Hängt an [[task:belege sammeln]] und [[TSK-1]]']);

        $this->assertSame("Hängt an [[task:{$target->id}]] und [[TSK-1]]", $task->description);
        $this->assertSame(1, Link::query()->where('kind', LinkKind::Mention)->where('origin', 'description')->where('target_id', $target->id)->count());
    }

    public function test_titles_resolve_only_when_unique(): void
    {
        $unique = Doc::factory()->create(['user_id' => $this->user->id, 'title' => 'Belege']);
        Doc::factory()->count(2)->create(['user_id' => $this->user->id, 'title' => 'Doppelt']);

        $doc = app(CreateDoc::class)->handle($this->actor, ['title' => 'X', 'body' => '[[doc:belege|Die Belege]] und [[doc:Doppelt]]']);

        $this->assertSame("[[doc:{$unique->id}|Die Belege]] und [[doc:Doppelt]]", $doc->body);
        $this->assertSame([$unique->id], $doc->outgoingLinks()->pluck('target_id')->all());
    }

    public function test_removing_a_mention_removes_only_that_fields_link(): void
    {
        $target = Task::factory()->create(['user_id' => $this->user->id]);
        $task = app(CreateTask::class)->handle($this->actor, ['title' => 'A', 'description' => "[[task:{$target->id}]]"]);
        app(AddComment::class)->handle($this->actor, $task, ['body' => "Auch [[task:{$target->id}]]"]);

        app(UpdateTask::class)->handle($this->actor, $task, ['description' => 'nichts mehr']);

        $this->assertSame(['comment:'.$task->comments()->value('id')], Link::query()->pluck('origin')->all());
    }

    public function test_deleting_a_comment_removes_its_links(): void
    {
        $task = Task::factory()->create(['user_id' => $this->user->id]);
        $target = Doc::factory()->create(['user_id' => $this->user->id]);
        $comment = app(AddComment::class)->handle($this->actor, $task, ['body' => "[[doc:{$target->id}]]"]);
        $this->assertSame(1, Link::query()->count());

        app(DeleteComment::class)->handle($this->actor, $comment);

        $this->assertSame(0, Link::query()->count());
    }

    public function test_foreign_unknown_and_self_mentions_create_no_links(): void
    {
        $foreign = Task::factory()->create();
        $task = Task::factory()->create(['user_id' => $this->user->id]);

        app(UpdateTask::class)->handle($this->actor, $task, ['description' => "[[task:{$foreign->id}]] [[task:01kbtd0f7z0a5m2q3r4s5t6v7w]] [[task:{$task->id}]] [[task:{$foreign->title}]]"]);

        $this->assertSame(0, Link::query()->count());
    }

    public function test_targets_are_notified_live(): void
    {
        Event::fake([EntityChanged::class]);
        $target = Doc::factory()->create(['user_id' => $this->user->id]);

        app(CreateTask::class)->handle($this->actor, ['title' => 'A', 'description' => "[[doc:{$target->id}]]"]);

        Event::assertDispatched(EntityChanged::class, fn (EntityChanged $event) => $event->type === 'doc' && $event->id === $target->id && $event->action === 'linked');
    }

    public function test_task_detail_includes_resolved_mentions(): void
    {
        $target = Doc::factory()->create(['user_id' => $this->user->id, 'title' => 'Reiseplan']);
        $task = app(CreateTask::class)->handle($this->actor, ['title' => 'A', 'description' => "[[doc:{$target->id}]] [[task:01kbtd0f7z0a5m2q3r4s5t6v7w]]"]);

        $this->actingAs($this->user)->get("/tasks/all?open={$task->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where("openTask.mentions.doc:{$target->id}.title", 'Reiseplan')
                ->where('openTask.mentions.task:01kbtd0f7z0a5m2q3r4s5t6v7w.trashed', true));
    }
}
