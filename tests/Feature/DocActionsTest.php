<?php

namespace Tests\Feature;

use App\Actions\Docs\CreateDoc;
use App\Actions\Docs\UpdateDoc;
use App\Events\EntityChanged;
use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Project;
use App\Models\Tag;
use App\Models\User;
use App\Support\Actor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class DocActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->workspaceUser();
    }

    public function test_creating_a_doc_in_a_folder_takes_the_folders_project(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);
        $other = Project::factory()->create(['user_id' => $this->user->id]);
        $folder = DocFolder::factory()->inProject($project)->create();

        $this->actingAs($this->user)
            ->post('/docs', ['title' => 'Belege', 'folder_id' => $folder->id, 'project_id' => $other->id])
            ->assertRedirect();

        $doc = Doc::query()->firstOrFail();
        $this->assertSame($project->id, $doc->project_id);
        $this->assertSame($folder->id, $doc->folder_id);
        $this->assertSame('created', $doc->activities()->value('event'));
    }

    public function test_moving_a_doc_to_another_project_leaves_a_foreign_folder(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);
        $other = Project::factory()->create(['user_id' => $this->user->id]);
        $folder = DocFolder::factory()->inProject($project)->create();
        $doc = Doc::factory()->inFolder($folder)->create();

        $this->actingAs($this->user)->patch("/docs/{$doc->id}", ['project_id' => $other->id])->assertRedirect();

        $doc->refresh();
        $this->assertSame($other->id, $doc->project_id);
        $this->assertNull($doc->folder_id);
    }

    public function test_project_tags_are_dropped_when_a_doc_leaves_the_project(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);
        $projectTag = Tag::factory()->create(['user_id' => $this->user->id, 'project_id' => $project->id]);
        $globalTag = Tag::factory()->create(['user_id' => $this->user->id]);
        $doc = app(CreateDoc::class)->handle(Actor::user($this->user), ['title' => 'A', 'project_id' => $project->id, 'tag_ids' => [$projectTag->id, $globalTag->id]]);

        app(UpdateDoc::class)->handle(Actor::user($this->user), $doc, ['project_id' => null]);

        $this->assertSame([$globalTag->id], $doc->tags()->pluck('tags.id')->all());
    }

    public function test_moving_a_folder_takes_its_subtree_into_the_target_project(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);
        $target = Project::factory()->create(['user_id' => $this->user->id]);
        $root = DocFolder::factory()->inProject($project)->create();
        $child = DocFolder::factory()->childOf($root)->create();
        $doc = Doc::factory()->inFolder($child)->create();

        $this->actingAs($this->user)->patch("/doc-folders/{$root->id}", ['project_id' => $target->id])->assertRedirect();

        $this->assertSame($target->id, $child->refresh()->project_id);
        $this->assertSame($target->id, $doc->refresh()->project_id);
        $this->assertSame($child->id, $doc->folder_id);
    }

    public function test_a_folder_cannot_move_into_its_own_subtree(): void
    {
        $root = DocFolder::factory()->create(['user_id' => $this->user->id]);
        $child = DocFolder::factory()->childOf($root)->create();

        $this->actingAs($this->user)->patch("/doc-folders/{$root->id}", ['parent_id' => $child->id])->assertSessionHasErrors('parent_id');
        $this->actingAs($this->user)->patch("/doc-folders/{$root->id}", ['parent_id' => $root->id])->assertSessionHasErrors('parent_id');
    }

    public function test_trashing_a_folder_cascades_and_restoring_brings_back_exactly_that(): void
    {
        $root = DocFolder::factory()->create(['user_id' => $this->user->id]);
        $child = DocFolder::factory()->childOf($root)->create();
        $doc = Doc::factory()->inFolder($child)->create();
        $trashedEarlier = Doc::factory()->inFolder($child)->create();

        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->actingAs($this->user)->delete("/docs/{$trashedEarlier->id}")->assertRedirect();
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->actingAs($this->user)->delete("/doc-folders/{$root->id}")->assertRedirect();

        $this->assertSoftDeleted($child);
        $this->assertSoftDeleted($doc);

        $this->actingAs($this->user)->post("/doc-folders/{$root->id}/restore")->assertRedirect();

        $this->assertNotSoftDeleted($child);
        $this->assertNotSoftDeleted($doc);
        $this->assertSoftDeleted($trashedEarlier);
    }

    public function test_restoring_a_doc_whose_folder_is_trashed_puts_it_in_the_project_root(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);
        $folder = DocFolder::factory()->inProject($project)->create();
        $doc = Doc::factory()->inFolder($folder)->create();
        $this->actingAs($this->user)->delete("/doc-folders/{$folder->id}");

        $this->actingAs($this->user)->post("/docs/{$doc->id}/restore")->assertRedirect();

        $doc->refresh();
        $this->assertNull($doc->deleted_at);
        $this->assertNull($doc->folder_id);
        $this->assertSame($project->id, $doc->project_id);
    }

    public function test_duplicate_copies_body_and_labels(): void
    {
        $tag = Tag::factory()->create(['user_id' => $this->user->id]);
        $doc = app(CreateDoc::class)->handle(Actor::user($this->user), ['title' => 'Plan', 'body' => '# Hallo', 'tag_ids' => [$tag->id]]);

        $this->actingAs($this->user)->post("/docs/{$doc->id}/duplicate")->assertRedirect();

        $copy = Doc::query()->where('title', 'Plan (Kopie)')->firstOrFail();
        $this->assertSame('# Hallo', $copy->body);
        $this->assertSame([$tag->id], $copy->tags()->pluck('tags.id')->all());
    }

    public function test_body_autosave_records_at_most_one_history_entry_per_window(): void
    {
        $doc = Doc::factory()->create(['user_id' => $this->user->id]);
        $actor = Actor::user($this->user);

        app(UpdateDoc::class)->handle($actor, $doc, ['body' => 'eins']);
        app(UpdateDoc::class)->handle($actor, $doc, ['body' => 'zwei']);
        $this->assertSame(1, $doc->activities()->count());

        Carbon::setTestNow(now()->addMinutes(UpdateDoc::BODY_HISTORY_MINUTES + 1));
        app(UpdateDoc::class)->handle($actor, $doc, ['body' => 'drei']);
        $this->assertSame(2, $doc->activities()->count());
    }

    public function test_foreign_docs_and_folders_are_not_reachable(): void
    {
        $foreignDoc = Doc::factory()->create();
        $foreignFolder = DocFolder::factory()->create();

        $this->actingAs($this->user)->patch("/docs/{$foreignDoc->id}", ['title' => 'x'])->assertNotFound();
        $this->actingAs($this->user)->delete("/docs/{$foreignDoc->id}")->assertNotFound();
        $this->actingAs($this->user)->patch("/doc-folders/{$foreignFolder->id}", ['name' => 'x'])->assertNotFound();
        $this->actingAs($this->user)->post('/docs', ['title' => 'x', 'folder_id' => $foreignFolder->id])->assertSessionHasErrors('folder_id');
    }

    public function test_changes_are_published_live(): void
    {
        Event::fake([EntityChanged::class]);
        $project = Project::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user)->post('/docs', ['title' => 'Live', 'project_id' => $project->id]);

        Event::assertDispatched(EntityChanged::class, fn (EntityChanged $event) => $event->type === 'doc' && $event->action === 'created' && in_array($project->id, $event->projectIds, true));
    }

    public function test_deleting_a_project_lifts_or_trashes_its_docs(): void
    {
        $parent = Project::factory()->create(['user_id' => $this->user->id]);
        $lifted = Project::factory()->childOf($parent)->create();
        $cascaded = Project::factory()->childOf($parent)->create();
        $liftedDoc = Doc::factory()->inFolder(DocFolder::factory()->inProject($lifted)->create())->create();
        $cascadedDoc = Doc::factory()->inProject($cascaded)->create();

        $this->actingAs($this->user)->delete("/projects/{$lifted->id}")->assertRedirect();
        $this->actingAs($this->user)->delete("/projects/{$cascaded->id}", ['mode' => 'cascade'])->assertRedirect();

        $this->assertSame($parent->id, $liftedDoc->refresh()->project_id);
        $this->assertSame($parent->id, $liftedDoc->folder->project_id);
        $this->assertSoftDeleted($cascadedDoc);
    }
}
