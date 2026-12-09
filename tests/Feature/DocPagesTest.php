<?php

namespace Tests\Feature;

use App\Models\Doc;
use App\Models\Link;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DocTreeBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_index_shows_the_tree_of_all_projects_without_the_inbox(): void
    {
        $root = Project::factory()->create(['user_id' => $this->user->id, 'name' => 'Finanzen']);
        $child = Project::factory()->create(['user_id' => $this->user->id, 'parent_id' => $root->id, 'name' => 'Steuer']);
        $archived = Project::factory()->create(['user_id' => $this->user->id, 'archived_at' => now()]);
        $rootDoc = Doc::factory()->inProject($root)->create();
        $childDoc = Doc::factory()->inProject($child)->create();
        Doc::factory()->inProject($archived)->create();
        Doc::factory()->create(['user_id' => $this->user->id]);
        Doc::factory()->create();

        $this->actingAs($this->user)->get('/docs')
            ->assertInertia(fn (Assert $page) => $page
                ->component('docs/index')
                ->where('scope', 'all')
                ->has('tree.projects', 2)
                ->where('tree.projects.0.project_id', $root->id)
                ->where('tree.projects.0.parent_project_id', null)
                ->where('tree.projects.1.parent_project_id', $root->id)
                ->where('tree.docs', fn ($docs) => collect($docs)->pluck('id')->sort()->values()->all() === collect([$rootDoc->id, $childDoc->id])->sort()->values()->all())
                ->where('openDoc', null)
                ->has('recent', 4));
    }

    public function test_docs_inbox_shows_only_docs_without_a_project(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);
        $inboxDoc = Doc::factory()->create(['user_id' => $this->user->id]);
        Doc::factory()->inProject($project)->create();

        $this->actingAs($this->user)->get('/docs/inbox')
            ->assertInertia(fn (Assert $page) => $page
                ->component('docs/index')
                ->where('scope', 'inbox')
                ->has('tree.docs', 1)
                ->where('tree.docs.0.id', $inboxDoc->id)
                ->has('tree.projects', 0));
    }

    public function test_doc_query_and_doc_url_open_the_doc_in_the_tree(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);
        $doc = Doc::factory()->inProject($project)->create();

        $this->actingAs($this->user)->get("/docs?doc={$doc->id}")
            ->assertInertia(fn (Assert $page) => $page->component('docs/index')->where('openDoc.doc.id', $doc->id));

        $this->actingAs($this->user)->get("/docs/{$doc->id}")
            ->assertInertia(fn (Assert $page) => $page->component('docs/index')->where('scope', 'all')->where('openDoc.doc.id', $doc->id));

        $this->actingAs($this->user)->get('/docs?doc='.Doc::factory()->create()->id)
            ->assertInertia(fn (Assert $page) => $page->where('openDoc', null));
    }

    public function test_the_docs_tree_loads_with_a_constant_number_of_queries(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            DocTreeBuilder::forAll($this->user);

            return count(DB::getQueryLog());
        };

        $first = Project::factory()->create(['user_id' => $this->user->id]);
        Doc::factory()->inProject($first)->create();
        $few = $count();

        foreach (range(1, 4) as $index) {
            $project = Project::factory()->create(['user_id' => $this->user->id, 'parent_id' => $first->id]);
            Doc::factory()->inProject($project)->create();
        }

        $this->assertSame($few, $count());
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
