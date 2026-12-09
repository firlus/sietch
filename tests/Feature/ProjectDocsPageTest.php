<?php

namespace Tests\Feature;

use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProjectDocsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_docs_tab_lists_the_folders_and_docs_of_this_project_subtree(): void
    {
        $user = $this->workspaceUser();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $child = Project::factory()->childOf($project)->create();
        $folder = DocFolder::factory()->inProject($project)->create();
        $doc = Doc::factory()->inFolder($folder)->create();
        $childDoc = Doc::factory()->inProject($child)->create();
        Doc::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->get("/projects/{$project->id}/docs")
            ->assertInertia(fn (Assert $page) => $page
                ->component('projects/docs')
                ->where('project.id', $project->id)
                ->has('tree.folders', 1)
                ->has('tree.docs', 2)
                ->where('tree.docs', fn ($docs) => collect($docs)->pluck('id')->sort()->values()->all() === collect([$doc->id, $childDoc->id])->sort()->values()->all())
                ->has('tree.projects', 1)
                ->where('openDoc', null));
    }

    public function test_the_doc_query_opens_a_doc_next_to_the_tree(): void
    {
        $user = $this->workspaceUser();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $doc = Doc::factory()->inProject($project)->create(['body' => 'Hallo']);

        $this->actingAs($user)->get("/projects/{$project->id}/docs?doc={$doc->id}")
            ->assertInertia(fn (Assert $page) => $page->where('openDoc.doc.id', $doc->id)->where('openDoc.doc.body', 'Hallo'));
    }

    public function test_foreign_projects_are_not_found(): void
    {
        $user = $this->workspaceUser();
        $foreign = Project::factory()->create();

        $this->actingAs($user)->get("/projects/{$foreign->id}/docs")->assertNotFound();
    }
}
