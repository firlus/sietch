<?php

namespace Tests\Feature;

use App\Mcp\Servers\SietchServer;
use App\Mcp\Tools\Projects\CreateProjectTool;
use App\Mcp\Tools\Projects\ListProjects;
use App\Mcp\Tools\Projects\UpdateProjectTool;
use App\Mcp\Tools\Tasks\AddTaskComment;
use App\Mcp\Tools\Tasks\CompleteTaskTool;
use App\Mcp\Tools\Tasks\CreateTaskTool;
use App\Mcp\Tools\Tasks\GetTask;
use App\Mcp\Tools\Tasks\ListTasks;
use App\Mcp\Tools\Tasks\UpdateTaskTool;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class McpToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_mcp_endpoint_requires_an_oauth_token(): void
    {
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate');

        $this->getJson('/.well-known/oauth-protected-resource')->assertOk()->assertJsonStructure(['resource', 'authorization_servers']);
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->assertJsonPath('registration_endpoint', url('/oauth/register'));
    }

    public function test_agents_can_create_projects_and_tasks_by_name(): void
    {
        $user = $this->workspaceUser();

        SietchServer::actingAs($user)->tool(CreateProjectTool::class, ['name' => 'Haushalt', 'emoji' => '🏠'])->assertOk();
        SietchServer::actingAs($user)->tool(CreateProjectTool::class, ['name' => 'Küche', 'parent_id' => 'haushalt'])->assertOk();

        SietchServer::actingAs($user)->tool(CreateTaskTool::class, [
            'title' => 'Wasserhahn reparieren',
            'project_id' => 'Küche',
            'priority' => 'high',
            'due_date' => '2026-12-11',
        ])->assertOk()->assertSee(['Wasserhahn reparieren', 'Haushalt / Küche'])->assertDontSee('TSK-');

        $task = Task::query()->sole();
        $this->assertSame(Project::query()->where('name', 'Küche')->value('id'), $task->project_id);
        $this->assertSame('agent', $task->activities()->sole()->actor_type->value);

        SietchServer::actingAs($user)->tool(ListProjects::class)->assertOk()->assertSee('Haushalt / Küche');
        SietchServer::actingAs($user)->tool(UpdateProjectTool::class, ['project' => 'Küche', 'task_layout' => 'board'])->assertOk()->assertSee('"task_layout":"board"');
        $this->assertSame('board', Project::query()->where('name', 'Küche')->value('task_layout'));
        SietchServer::actingAs($user)->tool(UpdateProjectTool::class, ['project' => 'Küche', 'task_layout' => 'grid'])->assertHasErrors();
        SietchServer::actingAs($user)->tool(ListTasks::class, ['project' => 'Haushalt'])->assertOk()->assertSee('Wasserhahn reparieren');
    }

    public function test_agents_update_complete_and_comment_using_task_titles_or_ids(): void
    {
        $user = $this->workspaceUser();
        $task = Task::factory()->create(['user_id' => $user->id, 'title' => 'Fähre buchen']);

        SietchServer::actingAs($user)->tool(UpdateTaskTool::class, ['task' => 'fähre buchen', 'status' => 'waiting', 'description' => 'Warte auf Bestätigung'])->assertOk();
        $this->assertSame('waiting', $task->refresh()->status->value);

        SietchServer::actingAs($user)->tool(AddTaskComment::class, ['task' => $task->id, 'body' => 'Bestätigung kam per Mail.'])->assertOk();
        SietchServer::actingAs($user)->tool(CompleteTaskTool::class, ['tasks' => ['Fähre buchen']])->assertOk();
        $this->assertSame('done', $task->refresh()->status->value);

        SietchServer::actingAs($user)->tool(GetTask::class, ['task' => 'Fähre buchen'])->assertOk()->assertSee(['Bestätigung kam per Mail.', 'completed']);
    }

    public function test_ambiguous_titles_list_the_candidates_and_old_keys_fail(): void
    {
        $user = $this->workspaceUser();
        $project = Project::factory()->create(['user_id' => $user->id, 'name' => 'Garten']);
        $first = Task::factory()->create(['user_id' => $user->id, 'title' => 'Einkaufen']);
        $second = Task::factory()->inProject($project)->create(['title' => 'Einkaufen']);

        SietchServer::actingAs($user)->tool(GetTask::class, ['task' => 'einkaufen'])
            ->assertHasErrors()
            ->assertSee([$first->id, $second->id, 'Garten', 'Eingang']);

        SietchServer::actingAs($user)->tool(GetTask::class, ['task' => 'TSK-1'])->assertHasErrors()->assertSee('Keine Aufgabe');
        SietchServer::actingAs($user)->tool(GetTask::class, ['task' => $second->id])->assertOk()->assertSee('/tasks/all?open='.$second->id);
    }

    public function test_agents_cannot_reach_other_users_data(): void
    {
        $user = $this->workspaceUser();
        $foreign = Task::factory()->create(['title' => 'Geheim']);

        SietchServer::actingAs($user)->tool(GetTask::class, ['task' => $foreign->id])->assertHasErrors();
        SietchServer::actingAs($user)->tool(ListTasks::class)->assertOk()->assertDontSee('Geheim');
    }

    public function test_invalid_input_returns_a_readable_error(): void
    {
        $user = $this->workspaceUser();

        SietchServer::actingAs($user)->tool(CreateTaskTool::class, ['title' => 'Termin', 'due_date' => 'nächsten Freitag'])->assertHasErrors();
        SietchServer::actingAs($user)->tool(CreateTaskTool::class, ['title' => 'Joggen', 'recurrence_rule' => 'manchmal'])->assertHasErrors();
    }
}
