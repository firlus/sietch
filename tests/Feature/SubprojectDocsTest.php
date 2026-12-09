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

    public function test_by_default_only_own_docs_are_shown(): void
    {
        $finanzen = Project::factory()->create(['user_id' => $this->user->id]);
        $steuer = Project::factory()->childOf($finanzen)->create();
        Doc::factory()->inProject($steuer)->create();

        $tree = DocTreeBuilder::for($this->user, $finanzen);

        $this->assertSame([], $tree['docs']);
        $this->assertSame([], $tree['projects']);
    }

    public function test_enabled_subprojects_appear_as_project_folders_following_their_own_setting(): void
    {
        $finanzen = Project::factory()->create(['user_id' => $this->user->id, 'include_subproject_docs' => true]);
        $steuer = Project::factory()->childOf($finanzen)->create(['name' => 'Steuer 2026']);
        $belege = Project::factory()->childOf($steuer)->create();
        $archived = Project::factory()->childOf($finanzen)->archived()->create();
        $steuerDoc = Doc::factory()->inFolder(DocFolder::factory()->inProject($steuer)->create())->create();
        Doc::factory()->inProject($belege)->create();
        Doc::factory()->inProject($archived)->create();

        $tree = DocTreeBuilder::for($this->user, $finanzen);

        $this->assertSame(['project:'.$steuer->id], array_column($tree['projects'], 'id'));
        $this->assertSame([$steuerDoc->id], array_column($tree['docs'], 'id'));

        $steuer->update(['include_subproject_docs' => true]);
        $tree = DocTreeBuilder::for($this->user, $finanzen->refresh());
        $this->assertCount(2, $tree['projects']);
        $this->assertCount(2, $tree['docs']);
    }

    public function test_the_tree_uses_a_fixed_number_of_queries(): void
    {
        $count = function (int $children): int {
            $parent = Project::factory()->create(['user_id' => $this->user->id, 'include_subproject_docs' => true]);
            Project::factory()->count($children)->childOf($parent)->create(['include_subproject_docs' => true])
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

    public function test_the_setting_can_be_changed_and_is_shown_in_the_docs_tab(): void
    {
        $project = Project::factory()->create(['user_id' => $this->user->id]);
        $child = Project::factory()->childOf($project)->create();
        Doc::factory()->inProject($child)->create();

        $this->actingAs($this->user)->patch("/projects/{$project->id}", ['include_subproject_docs' => true])->assertRedirect();

        $this->assertTrue($project->refresh()->include_subproject_docs);
        $this->actingAs($this->user)->get("/projects/{$project->id}/docs")
            ->assertInertia(fn (Assert $page) => $page->has('tree.projects', 1)->has('tree.docs', 1)->where('project.include_subproject_docs', true));
    }

    public function test_foreign_projects_stay_untouched(): void
    {
        $foreign = Project::factory()->create();

        $this->actingAs($this->user)->patch("/projects/{$foreign->id}", ['include_subproject_docs' => true])->assertNotFound();
        $this->assertFalse($foreign->refresh()->include_subproject_docs);
    }
}
