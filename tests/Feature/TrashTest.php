<?php

namespace Tests\Feature;

use App\Enums\LinkKind;
use App\Models\Activity;
use App\Models\Comment;
use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Link;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrashTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->workspaceUser();
    }

    public function test_the_trash_lists_only_roots_with_their_included_items(): void
    {
        $parent = Task::factory()->create(['user_id' => $this->user->id]);
        Task::factory()->create(['user_id' => $this->user->id, 'parent_id' => $parent->id]);
        $folder = DocFolder::factory()->create(['user_id' => $this->user->id]);
        Doc::factory()->inFolder($folder)->count(2)->create();
        Task::factory()->create()->delete();

        $this->actingAs($this->user)->delete("/tasks/{$parent->id}");
        $this->actingAs($this->user)->delete("/doc-folders/{$folder->id}");

        $this->actingAs($this->user)->get('/trash')
            ->assertInertia(fn (Assert $page) => $page
                ->component('trash/index')
                ->has('items', 2)
                ->where('items', fn ($items) => collect($items)->firstWhere('type', 'task')['included'] === 1
                    && collect($items)->firstWhere('type', 'doc_folder')['included'] === 2));
    }

    public function test_purging_removes_subtree_comments_history_and_links(): void
    {
        $folder = DocFolder::factory()->create(['user_id' => $this->user->id]);
        $doc = Doc::factory()->inFolder($folder)->create();
        $task = Task::factory()->create(['user_id' => $this->user->id]);
        $doc->comments()->create(['user_id' => $this->user->id, 'body' => 'x', 'actor_type' => 'user', 'actor_name' => 'Michi']);
        $doc->activities()->create(['user_id' => $this->user->id, 'event' => 'created', 'actor_type' => 'user', 'actor_name' => 'Michi']);
        Link::factory()->between($task, $doc, LinkKind::Related)->create();
        $this->actingAs($this->user)->delete("/doc-folders/{$folder->id}");

        $this->actingAs($this->user)->delete("/trash/doc_folder/{$folder->id}")->assertRedirect();

        $this->assertNull(Doc::withTrashed()->find($doc->id));
        $this->assertNull(DocFolder::withTrashed()->find($folder->id));
        $this->assertSame(0, Comment::query()->count());
        $this->assertSame(0, Activity::query()->where('subject_id', $doc->id)->count());
        $this->assertSame(0, Link::query()->count());
        $this->assertNotNull($task->fresh());
    }

    public function test_emptying_the_trash_and_restoring_through_existing_routes(): void
    {
        $kept = Task::factory()->create(['user_id' => $this->user->id]);
        $gone = Doc::factory()->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user)->delete("/tasks/{$kept->id}");
        $this->actingAs($this->user)->delete("/docs/{$gone->id}");

        $this->actingAs($this->user)->post("/tasks/{$kept->id}/restore")->assertRedirect();
        $this->actingAs($this->user)->delete('/trash')->assertRedirect();

        $this->assertNotNull($kept->fresh());
        $this->assertNull(Doc::withTrashed()->find($gone->id));
    }

    public function test_the_daily_command_purges_items_older_than_thirty_days(): void
    {
        $old = Doc::factory()->create(['user_id' => $this->user->id]);
        $recent = Doc::factory()->create(['user_id' => $this->user->id]);
        Carbon::setTestNow('2026-11-01 10:00:00');
        $old->delete();
        Carbon::setTestNow('2026-11-03 10:00:00');
        $recent->delete();

        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->artisan('sietch:purge-trash')->assertSuccessful();

        $this->assertNull(Doc::withTrashed()->find($old->id));
        $this->assertNotNull(Doc::withTrashed()->find($recent->id));
    }

    public function test_foreign_and_live_items_cannot_be_purged(): void
    {
        $foreign = Doc::factory()->create();
        $foreign->delete();
        $live = Doc::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->delete("/trash/doc/{$foreign->id}")->assertNotFound();
        $this->actingAs($this->user)->delete("/trash/doc/{$live->id}")->assertNotFound();
        $this->assertNotNull(Doc::withTrashed()->find($foreign->id));
    }
}
