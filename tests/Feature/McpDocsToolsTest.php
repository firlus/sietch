<?php

namespace Tests\Feature;

use App\Enums\ActorType;
use App\Enums\LinkKind;
use App\Mcp\Servers\SietchServer;
use App\Mcp\Tools\Docs\AddDocComment;
use App\Mcp\Tools\Docs\CreateDocTool;
use App\Mcp\Tools\Docs\DeleteDocTool;
use App\Mcp\Tools\Docs\GetDoc;
use App\Mcp\Tools\Docs\ListDocs;
use App\Mcp\Tools\Docs\RestoreDocTool;
use App\Mcp\Tools\Docs\UpdateDocTool;
use App\Mcp\Tools\Folders\CreateFolderTool;
use App\Mcp\Tools\Folders\ListFolders;
use App\Mcp\Tools\Folders\UpdateFolderTool;
use App\Mcp\Tools\Links\CreateLinkTool;
use App\Mcp\Tools\Links\DeleteLinkTool;
use App\Mcp\Tools\Links\ListLinks;
use App\Mcp\Tools\Tasks\GetTask;
use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Link;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class McpDocsToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->workspaceUser();
    }

    public function test_agents_create_folders_and_docs_with_mentions_that_become_links(): void
    {
        $task = Task::factory()->create(['user_id' => $this->user->id, 'title' => 'Steuerberater anrufen']);
        Project::factory()->create(['user_id' => $this->user->id, 'name' => 'Finanzen']);

        SietchServer::actingAs($this->user)->tool(CreateFolderTool::class, ['name' => 'Steuer', 'project_id' => 'finanzen'])->assertOk();
        SietchServer::actingAs($this->user)->tool(CreateDocTool::class, ['title' => 'Belege 2026', 'folder_id' => 'steuer', 'body' => "Offen: [[task:{$task->title}]]"])
            ->assertOk()
            ->assertSee('Finanzen')
            ->assertSee("[[task:{$task->id}]]");

        $doc = Doc::query()->firstOrFail();
        $this->assertSame(DocFolder::query()->value('project_id'), $doc->project_id);
        $this->assertSame(ActorType::Agent, $doc->activities()->firstOrFail()->actor_type);

        SietchServer::actingAs($this->user)->tool(ListLinks::class, ['entity' => $task->title])->assertOk()->assertSee('Belege 2026')->assertSee('mention');
        SietchServer::actingAs($this->user)->tool(GetTask::class, ['task' => $task->title])->assertOk()->assertSee('Belege 2026');
        SietchServer::actingAs($this->user)->tool(ListFolders::class, ['project' => 'Finanzen'])->assertOk()->assertSee('Steuer')->assertSee('Belege 2026');
    }

    public function test_update_appends_and_get_returns_the_body(): void
    {
        $doc = Doc::factory()->create(['user_id' => $this->user->id, 'title' => 'Journal', 'body' => 'Tag 1']);

        SietchServer::actingAs($this->user)->tool(UpdateDocTool::class, ['doc' => 'journal', 'append' => 'Tag 2'])->assertOk();

        $this->assertSame("Tag 1\n\nTag 2", $doc->refresh()->body);
        SietchServer::actingAs($this->user)->tool(GetDoc::class, ['doc' => $doc->id])->assertOk()->assertSee('Tag 2');
    }

    public function test_ambiguous_titles_name_the_candidates(): void
    {
        $docs = Doc::factory()->count(2)->create(['user_id' => $this->user->id, 'title' => 'Notizen']);

        SietchServer::actingAs($this->user)->tool(GetDoc::class, ['doc' => 'Notizen'])
            ->assertHasErrors()
            ->assertSee($docs[0]->id)
            ->assertSee($docs[1]->id);
    }

    public function test_delete_restore_list_and_comment(): void
    {
        $doc = Doc::factory()->create(['user_id' => $this->user->id, 'title' => 'Plan', 'body' => 'Urlaub an der See']);

        SietchServer::actingAs($this->user)->tool(ListDocs::class, ['search' => 'see'])->assertOk()->assertSee('Plan');
        SietchServer::actingAs($this->user)->tool(AddDocComment::class, ['doc' => 'Plan', 'body' => 'Passt'])->assertOk();
        SietchServer::actingAs($this->user)->tool(DeleteDocTool::class, ['doc' => 'Plan'])->assertOk();
        $this->assertSoftDeleted($doc);
        SietchServer::actingAs($this->user)->tool(RestoreDocTool::class, ['doc' => $doc->id])->assertOk();
        $this->assertNotSoftDeleted($doc);
        $this->assertSame(1, $doc->comments()->count());
    }

    public function test_manual_links_can_be_created_and_deleted_but_mentions_stay(): void
    {
        $task = Task::factory()->create(['user_id' => $this->user->id, 'title' => 'Hecke schneiden']);
        $project = Project::factory()->create(['user_id' => $this->user->id, 'name' => 'Garten']);
        $doc = Doc::factory()->create(['user_id' => $this->user->id]);
        Link::factory()->between($doc, $task, LinkKind::Mention, 'body')->create();

        SietchServer::actingAs($this->user)->tool(CreateLinkTool::class, ['from' => $task->title, 'to' => 'Garten'])->assertOk();
        $this->assertSame(1, Link::query()->where('kind', LinkKind::Related)->where('target_id', $project->id)->count());

        SietchServer::actingAs($this->user)->tool(DeleteLinkTool::class, ['from' => "project:{$project->id}", 'to' => $task->title])->assertOk();
        SietchServer::actingAs($this->user)->tool(DeleteLinkTool::class, ['from' => "doc:{$doc->id}", 'to' => $task->title])->assertHasErrors()->assertSee('Erwähnung');
        $this->assertSame(1, Link::query()->count());
    }

    public function test_foreign_data_is_unreachable(): void
    {
        $foreignDoc = Doc::factory()->create(['title' => 'Fremd']);
        $foreignFolder = DocFolder::factory()->create(['name' => 'Fremdordner']);

        SietchServer::actingAs($this->user)->tool(GetDoc::class, ['doc' => $foreignDoc->id])->assertHasErrors();
        SietchServer::actingAs($this->user)->tool(GetDoc::class, ['doc' => 'Fremd'])->assertHasErrors();
        SietchServer::actingAs($this->user)->tool(UpdateFolderTool::class, ['folder' => $foreignFolder->id, 'name' => 'x'])->assertHasErrors();
        SietchServer::actingAs($this->user)->tool(ListLinks::class, ['entity' => "doc:{$foreignDoc->id}"])->assertHasErrors();
        SietchServer::actingAs($this->user)->tool(ListDocs::class, [])->assertOk()->assertDontSee('Fremd');
    }
}
