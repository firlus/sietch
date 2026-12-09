<?php

namespace Tests\Feature;

use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Project;
use App\Models\User;
use App\Support\DocTreeBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SubprojectDocsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->workspaceUser();
    }

    public function test_subprojects_and_grandchildren_always_appear_as_project_folders(): void
    {
        $finanzen = Project::factory()->create(['user_id' => $this->user->id]);
        $steuer = Project::factory()->childOf($finanzen)->create(['name' => 'Steuer 2026']);
        $belege = Project::factory()->childOf($steuer)->create();
        $steuerDoc = Doc::factory()->inFolder(DocFolder::factory()->inProject($steuer)->create())->create();
        $belegeDoc = Doc::factory()->inProject($belege)->create();

        $tree = DocTreeBuilder::for($this->user, $finanzen);

        $this->assertSame(['project:'.$steuer->id, 'project:'.$belege->id], array_column($tree['projects'], 'id'));
        $this->assertSame($steuer->id, $tree['projects'][1]['parent_project_id']);
        $this->assertEqualsCanonicalizing([$steuerDoc->id, $belegeDoc->id], array_column($tree['docs'], 'id'));
    }

    public function test_archived_subprojects_and_their_children_are_hidden(): void
    {
        $finanzen = Project::factory()->create(['user_id' => $this->user->id]);
        $archived = Project::factory()->childOf($finanzen)->archived()->create();
        $below = Project::factory()->childOf($archived)->create();
        Doc::factory()->inProject($archived)->create();
        Doc::factory()->inProject($below)->create();

        $tree = DocTreeBuilder::for($this->user, $finanzen);

        $this->assertSame([], $tree['projects']);
        $this->assertSame([], $tree['docs']);
    }

    public function test_the_tree_uses_a_fixed_number_of_queries(): void
    {
        $count = function (int $children): int {
            $parent = Project::factory()->create(['user_id' => $this->user->id]);
            Project::factory()->count($children)->childOf($parent)->create()
                ->each(fn (Project $child) => Doc::factory()->inProject($child)->create());
            $queries = 0;
            DB::listen(function () use (&$queries) {
                $queries++;
            });
            DocTreeBuilder::for($this->user, $parent);

            return $queries;
        };

        $this->assertSame($count(1), $count(5));
    }

    public function test_the_docs_tab_shows_subprojects_and_the_setting_is_gone(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);
        $child = Project::factory()->childOf($project)->create();
        Doc::factory()->inProject($child)->create();

        $this->actingAs($this->user)->get("/projects/{$project->id}/docs")
            ->assertInertia(fn (Assert $page) => $page->has('tree.projects', 1)->has('tree.docs', 1)->missing('project.include_subproject_docs'));

        $this->actingAs($this->user)->patch("/projects/{$project->id}", ['include_subproject_docs' => false])->assertRedirect();
        $this->assertArrayNotHasKey('include_subproject_docs', $project->refresh()->getAttributes());
    }
}
