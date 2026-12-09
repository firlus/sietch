<?php

namespace Tests\Feature;

use App\Enums\LinkKind;
use App\Models\Doc;
use App\Models\Link;
use App\Models\Task;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LinkModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_linked_entities_are_visible_from_both_sides_and_deduplicated(): void
    {
        $user = $this->workspaceUser();
        $task = Task::factory()->create(['user_id' => $user->id]);
        $doc = Doc::factory()->create(['user_id' => $user->id]);
        Link::factory()->between($doc, $task, LinkKind::Mention, 'body')->create();
        $related = Link::factory()->between($task, $doc)->create();

        $fromTask = $task->linkedEntities($user);
        $fromDoc = $doc->linkedEntities($user);

        $this->assertCount(1, $fromTask);
        $this->assertSame($doc->id, $fromTask[0]['id']);
        $this->assertEqualsCanonicalizing(['mention', 'related'], $fromTask[0]['kinds']);
        $this->assertSame([$related->id], $fromTask[0]['link_ids']);
        $this->assertSame($task->id, $fromDoc[0]['id']);
    }

    public function test_duplicate_related_links_are_rejected(): void
    {
        $user = $this->workspaceUser();
        $task = Task::factory()->create(['user_id' => $user->id]);
        $doc = Doc::factory()->create(['user_id' => $user->id]);
        Link::factory()->between($task, $doc)->create();

        $this->expectException(UniqueConstraintViolationException::class);
        Link::factory()->between($task, $doc)->create();
    }

    public function test_force_deleting_an_entity_removes_its_links(): void
    {
        $user = $this->workspaceUser();
        $task = Task::factory()->create(['user_id' => $user->id]);
        $doc = Doc::factory()->create(['user_id' => $user->id]);
        Link::factory()->between($task, $doc)->create();
        Link::factory()->between($doc, $task, LinkKind::Mention, 'body')->create();

        $doc->delete();
        $this->assertSame(2, Link::query()->count());
        $this->assertTrue($task->linkedEntities($user)[0]['trashed']);

        $doc->forceDelete();
        $this->assertSame(0, Link::query()->count());
    }
}
