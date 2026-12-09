<?php

namespace Tests\Feature;

use App\Enums\LinkKind;
use App\Events\EntityChanged;
use App\Models\Doc;
use App\Models\Link;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ManualLinksTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->workspaceUser();
    }

    /**
     * @return array<string, string>
     */
    private function payload(Task|Doc|Project $source, Task|Doc|Project $target): array
    {
        return ['source_type' => $source->linkType(), 'source_id' => $source->getKey(), 'target_type' => $target->linkType(), 'target_id' => $target->getKey()];
    }

    public function test_linking_is_idempotent_in_both_directions_and_recorded_on_both_sides(): void
    {
        $task = Task::factory()->create(['user_id' => $this->user->id]);
        $doc = Doc::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->post('/links', $this->payload($task, $doc))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post('/links', $this->payload($doc, $task))->assertRedirect();

        $this->assertSame(1, Link::query()->count());
        $this->assertSame('linked', $task->activities()->value('event'));
        $this->assertSame('linked', $doc->activities()->value('event'));
    }

    public function test_foreign_and_self_links_are_rejected(): void
    {
        $task = Task::factory()->create(['user_id' => $this->user->id]);
        $foreign = Task::factory()->create();

        $this->actingAs($this->user)->post('/links', $this->payload($task, $foreign))->assertSessionHasErrors('target_id');
        $this->actingAs($this->user)->post('/links', $this->payload($task, $task))->assertSessionHasErrors('target_id');
        $this->actingAs($this->user)->post('/links', ['source_type' => 'user', 'source_id' => '1', 'target_type' => 'task', 'target_id' => $task->id])->assertSessionHasErrors('source_type');
        $this->assertSame(0, Link::query()->count());
    }

    public function test_unlinking_removes_related_links_but_not_mentions(): void
    {
        $task = Task::factory()->create(['user_id' => $this->user->id]);
        $project = Project::factory()->create(['user_id' => $this->user->id]);
        $related = Link::factory()->between($task, $project)->create();
        $mention = Link::factory()->between($task, $project, LinkKind::Mention, 'description')->create();
        $foreign = Link::factory()->create();

        $this->actingAs($this->user)->delete("/links/{$mention->id}")->assertSessionHasErrors('link');
        $this->actingAs($this->user)->delete("/links/{$foreign->id}")->assertNotFound();
        $this->actingAs($this->user)->delete("/links/{$related->id}")->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$mention->id, $foreign->id], Link::query()->pluck('id')->all());
        $this->assertSame('unlinked', $task->activities()->latest('created_at')->value('event'));
    }

    public function test_both_sides_are_notified_live(): void
    {
        Event::fake([EntityChanged::class]);
        $task = Task::factory()->create(['user_id' => $this->user->id]);
        $doc = Doc::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->post('/links', $this->payload($task, $doc));

        Event::assertDispatched(EntityChanged::class, fn (EntityChanged $event) => $event->type === 'task' && $event->action === 'linked');
        Event::assertDispatched(EntityChanged::class, fn (EntityChanged $event) => $event->type === 'doc' && $event->action === 'linked');
    }

    public function test_task_detail_lists_linked_entities(): void
    {
        $task = Task::factory()->create(['user_id' => $this->user->id]);
        $doc = Doc::factory()->create(['user_id' => $this->user->id, 'title' => 'Konzept']);
        $link = Link::factory()->between($doc, $task)->create();

        $this->actingAs($this->user)->get("/tasks/all?open={$task->key}")
            ->assertInertia(fn (Assert $page) => $page
                ->has('openTask.links', 1)
                ->where('openTask.links.0.title', 'Konzept')
                ->where('openTask.links.0.kinds', ['related'])
                ->where('openTask.links.0.link_ids', [$link->id]));
    }

    public function test_a_new_link_shows_up_on_both_sides(): void
    {
        $task = Task::factory()->create(['user_id' => $this->user->id]);
        $other = Task::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->post('/links', $this->payload($task, $other));

        $this->actingAs($this->user)->get("/tasks/all?open={$task->key}")->assertInertia(fn (Assert $page) => $page->where('openTask.links.0.id', $other->id));
        $this->actingAs($this->user)->get("/tasks/all?open={$other->key}")->assertInertia(fn (Assert $page) => $page->where('openTask.links.0.id', $task->id));
    }
}
