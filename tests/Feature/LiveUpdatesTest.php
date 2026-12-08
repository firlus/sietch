<?php

namespace Tests\Feature;

use App\Actions\Tasks\UpdateTask;
use App\Events\EntityChanged;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class LiveUpdatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_changes_are_broadcast_to_the_user_every_affected_project_lineage_and_tag(): void
    {
        $user = $this->workspaceUser();
        $parent = Project::factory()->create(['user_id' => $user->id]);
        $child = Project::factory()->childOf($parent)->create();
        $target = Project::factory()->create(['user_id' => $user->id]);
        $tag = Tag::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->inProject($child)->create();
        $task->tags()->attach($tag);

        Event::fake([EntityChanged::class]);

        app(UpdateTask::class)->handle($this->actorFor($user), $task, ['project_id' => $target->id]);

        Event::assertDispatched(EntityChanged::class, function (EntityChanged $event) use ($user, $parent, $child, $target, $tag, $task) {
            $channels = collect($event->broadcastOn())->map->name->all();

            return $event->id === $task->id
                && $event->broadcastAs() === 'entity.changed'
                && in_array('private-users.'.$user->id, $channels, true)
                && in_array('private-projects.'.$child->id, $channels, true)
                && in_array('private-projects.'.$parent->id, $channels, true)
                && in_array('private-projects.'.$target->id, $channels, true)
                && in_array('private-tags.'.$tag->id, $channels, true);
        });
    }

    public function test_channel_authorization_is_limited_to_the_owner(): void
    {
        $user = $this->workspaceUser();
        $own = Project::factory()->create(['user_id' => $user->id]);
        $foreign = Project::factory()->create();
        $channels = Broadcast::driver()->getChannels();

        $this->assertTrue($channels['projects.{projectId}']($user, $own->id));
        $this->assertFalse($channels['projects.{projectId}']($user, $foreign->id));
        $this->assertTrue($channels['users.{id}']($user, $user->id));
        $this->assertFalse($channels['users.{id}']($user, $user->id + 1));
    }

    public function test_task_views_declare_live_props_on_the_right_channel(): void
    {
        $user = $this->workspaceUser();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $page = $this->actingAs($user)->get("/projects/{$project->id}/tasks")->assertOk()->viewData('page');

        $listeners = collect($page['liveProps']['tasks']['listeners'] ?? [])->pluck('channel.name')->all();
        $this->assertContains('projects.'.$project->id, $listeners);
    }
}
