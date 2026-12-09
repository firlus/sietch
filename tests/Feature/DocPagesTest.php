<?php

namespace Tests\Feature;

use App\Models\Doc;
use App\Models\Link;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DocPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->workspaceUser();
    }

    public function test_index_lists_inbox_and_recent_docs_of_the_user(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id, 'name' => 'Finanzen']);
        $inboxDoc = Doc::factory()->create(['user_id' => $this->user->id]);
        Doc::factory()->inProject($project)->create();
        Doc::factory()->create();

        $this->actingAs($this->user)->get('/docs')
            ->assertInertia(fn (Assert $page) => $page
                ->component('docs/index')
                ->has('inbox.docs', 1)
                ->where('inbox.docs.0.id', $inboxDoc->id)
                ->has('recent', 2));
    }

    public function test_show_returns_body_mentions_links_and_comments(): void
    {
        $task = Task::factory()->create(['user_id' => $this->user->id, 'title' => 'Belege sammeln']);
        $this->actingAs($this->user)->post('/docs', ['title' => 'Steuer', 'body' => "Siehe [[task:{$task->title}]]", 'open' => true])->assertRedirect();
        $doc = Doc::query()->firstOrFail();
        $this->actingAs($this->user)->post("/docs/{$doc->id}/comments", ['body' => 'Erledigt?'])->assertRedirect();

        $this->actingAs($this->user)->get("/docs/{$doc->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('docs/show')
                ->where('doc.doc.body', "Siehe [[task:{$task->id}]]")
                ->where("doc.mentions.task:{$task->id}.title", 'Belege sammeln')
                ->where('doc.links.0.id', $task->id)
                ->has('doc.comments', 1));
    }

    public function test_store_with_open_redirects_to_the_new_doc(): void
    {
        $this->actingAs($this->user)->post('/docs', ['title' => 'Ohne Titel', 'open' => true])
            ->assertRedirect('/docs/'.Doc::query()->value('id'));
    }

    public function test_comments_on_docs_sync_mentions(): void
    {
        $doc = Doc::factory()->create(['user_id' => $this->user->id]);
        $task = Task::factory()->create(['user_id' => $this->user->id, 'title' => 'Belege prüfen']);

        $this->actingAs($this->user)->post("/docs/{$doc->id}/comments", ['body' => "[[task:{$task->title}]]"])->assertRedirect();

        $this->assertSame(1, Link::query()->where('source_id', $doc->id)->where('target_id', $task->id)->count());
    }

    public function test_trashed_and_foreign_docs_are_not_found(): void
    {
        $trashed = Doc::factory()->create(['user_id' => $this->user->id]);
        $trashed->delete();
        $foreign = Doc::factory()->create();

        $this->actingAs($this->user)->get("/docs/{$trashed->id}")->assertNotFound();
        $this->actingAs($this->user)->get("/docs/{$foreign->id}")->assertNotFound();
        $this->actingAs($this->user)->post("/docs/{$foreign->id}/comments", ['body' => 'x'])->assertNotFound();
    }
}
