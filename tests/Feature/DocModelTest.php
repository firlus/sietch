<?php

namespace Tests\Feature;

use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Project;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DocModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_docs_in_subprojects_count_towards_their_ancestors(): void
    {
        $user = $this->workspaceUser();
        $parent = Project::factory()->create(['user_id' => $user->id]);
        $child = Project::factory()->childOf($parent)->create();
        $doc = Doc::factory()->inProject($child)->create();

        $this->assertTrue(Doc::query()->inProject($parent)->whereKey($doc->id)->exists());
        $this->assertFalse(Doc::query()->inProject($parent, includeDescendants: false)->whereKey($doc->id)->exists());
    }

    public function test_folder_subtree_and_path(): void
    {
        $user = $this->workspaceUser();
        $root = DocFolder::factory()->create(['user_id' => $user->id, 'name' => 'Steuer']);
        $child = DocFolder::factory()->childOf($root)->create(['name' => 'Belege']);
        $grandchild = DocFolder::factory()->childOf($child)->create(['name' => 'Bank']);
        DocFolder::factory()->create(['user_id' => $user->id]);

        $this->assertEqualsCanonicalizing([$root->id, $child->id, $grandchild->id], $root->subtreeIds());
        $this->assertSame(['Steuer', 'Belege', 'Bank'], $grandchild->pathNames());
    }

    public function test_new_models_have_their_defaults_and_morph_aliases(): void
    {
        $project = new Project;
        $doc = new Doc;

        $this->assertFalse($project->include_subproject_docs);
        $this->assertSame('', $doc->body);
        $this->assertSame(Doc::class, Relation::getMorphedModel('doc'));
        $this->assertSame(DocFolder::class, Relation::getMorphedModel('doc_folder'));
    }

    public function test_route_bindings_only_find_own_docs(): void
    {
        Route::middleware(['web', 'auth'])->get('/_test/docs/{doc}', fn (Doc $doc) => $doc->id);
        $user = $this->workspaceUser();
        $own = Doc::factory()->create(['user_id' => $user->id]);
        $foreign = Doc::factory()->create();

        $this->actingAs($user)->get("/_test/docs/{$own->id}")->assertOk()->assertSee($own->id);
        $this->actingAs($user)->get("/_test/docs/{$foreign->id}")->assertNotFound();
    }
}
