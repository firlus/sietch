<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Doc;
use App\Models\Project;
use App\Models\Task;
use App\Support\Entities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EntitiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_finds_own_tasks_docs_and_projects_open_first(): void
    {
        $user = $this->workspaceUser();
        $done = Task::factory()->create(['user_id' => $user->id, 'title' => 'Steuer abgeben', 'status' => TaskStatus::Done]);
        $open = Task::factory()->create(['user_id' => $user->id, 'title' => 'Steuer vorbereiten', 'updated_at' => now()->subDay()]);
        $doc = Doc::factory()->create(['user_id' => $user->id, 'title' => 'Steuer Belege']);
        $project = Project::factory()->create(['user_id' => $user->id, 'name' => 'Steuer 2026']);
        Task::factory()->create(['title' => 'Steuer fremd']);

        $results = array_map(fn ($entity) => $entity->linkType().':'.$entity->getKey(), Entities::search($user, 'steuer'));

        $this->assertCount(4, $results);
        $this->assertSame('task:'.$done->id, end($results));
        $this->assertContains('task:'.$open->id, $results);
        $this->assertContains('doc:'.$doc->id, $results);
        $this->assertContains('project:'.$project->id, $results);
    }

    public function test_task_subtitles_are_project_paths(): void
    {
        $user = $this->workspaceUser();
        $project = Project::factory()->create(['user_id' => $user->id, 'name' => 'Haushalt']);
        $inProject = Task::factory()->inProject($project)->create();
        $inbox = Task::factory()->create(['user_id' => $user->id]);

        $this->assertSame('Haushalt', $inProject->linkSubtitle());
        $this->assertSame('Eingang', $inbox->linkSubtitle());
        $this->assertSame('/tasks/all?open='.$inbox->id, $inbox->linkUrl());
    }

    public function test_find_many_uses_one_query_per_type(): void
    {
        $user = $this->workspaceUser();
        $refs = [
            ...Task::factory()->count(3)->create(['user_id' => $user->id])->map(fn (Task $task) => ['type' => 'task', 'id' => $task->id]),
            ...Doc::factory()->count(3)->create(['user_id' => $user->id])->map(fn (Doc $doc) => ['type' => 'doc', 'id' => $doc->id]),
            ['type' => 'unknown', 'id' => 'x'],
        ];

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $found = Entities::findMany($user, $refs);

        $this->assertCount(6, $found);
        $this->assertSame(2, $queries);
    }

    public function test_present_marks_trashed_entities(): void
    {
        $user = $this->workspaceUser();
        $project = Project::factory()->create(['user_id' => $user->id, 'name' => 'Finanzen']);
        $doc = Doc::factory()->inProject($project)->create();
        $doc->delete();

        $presented = Entities::present(Entities::find($user, 'doc', $doc->id, withTrashed: true));

        $this->assertTrue($presented['trashed']);
        $this->assertSame('Finanzen', $presented['subtitle']);
        $this->assertSame('/docs/'.$doc->id, $presented['url']);
        $this->assertNull(Entities::find($user, 'doc', $doc->id));
    }

    public function test_search_endpoint_returns_only_own_entities(): void
    {
        $user = $this->workspaceUser();
        $own = Doc::factory()->create(['user_id' => $user->id, 'title' => 'Reiseplan']);
        Doc::factory()->create(['title' => 'Reiseplan fremd']);

        $this->actingAs($user)->getJson('/entities/search?q=reise&types=doc')
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.id', $own->id)
            ->assertJsonPath('results.0.type', 'doc');
    }

    public function test_docs_are_found_by_content_after_title_hits_with_a_clean_snippet(): void
    {
        $user = $this->workspaceUser();
        $byContent = Doc::factory()->create(['user_id' => $user->id, 'title' => 'Reise', 'body' => 'Vorher [[task:01kbtd0f7z0a5m2q3r4s5t6v7w|Pass]] prüfen und an die Steuer denken.', 'updated_at' => now()]);
        $byTitle = Doc::factory()->create(['user_id' => $user->id, 'title' => 'Steuer 2026', 'updated_at' => now()->subWeek()]);

        $results = Entities::searchPresented($user, 'steuer', ['doc']);

        $this->assertSame([$byTitle->id, $byContent->id], array_column($results, 'id'));
        $this->assertArrayNotHasKey('snippet', $results[0]);
        $this->assertStringContainsString('Pass prüfen und an die Steuer denken', $results[1]['snippet']);
        $this->assertStringNotContainsString('[[', $results[1]['snippet']);
    }
}
