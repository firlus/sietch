<?php

namespace Tests\Feature\Mail;

use App\Actions\Tasks\CreateTask;
use App\Enums\LinkKind;
use App\Models\Link;
use App\Models\Mail;
use App\Models\Mailbox;
use App\Support\Entities;
use App\Support\Trash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailEntityTest extends TestCase
{
    use RefreshDatabase;

    public function test_mails_are_searchable_mentionable_and_trashable(): void
    {
        $user = $this->workspaceUser();
        $mailbox = Mailbox::factory()->create(['user_id' => $user->id, 'name' => 'Privat']);
        $mail = Mail::factory()->create(['mailbox_id' => $mailbox->id, 'subject' => 'Rechnung März', 'from_name' => 'Stadtwerke']);
        Mail::factory()->create(['subject' => 'Rechnung fremd']);

        $results = Entities::search($user, 'rechnung', ['mail']);
        $this->assertSame([$mail->id], array_map(fn ($entity) => $entity->getKey(), $results));
        $this->assertSame('Stadtwerke · Privat', Entities::present($mail)['subtitle']);

        $task = app(CreateTask::class)->handle($this->actorFor($user), ['title' => 'Bezahlen', 'description' => 'Siehe [[mail:Rechnung März]]']);
        $this->assertSame("Siehe [[mail:{$mail->id}]]", $task->description);
        $this->assertTrue(Link::query()->where('kind', LinkKind::Mention)->where('target_type', 'mail')->where('target_id', $mail->id)->exists());

        $mail->delete();
        $this->assertSame(['mail'], array_column(Trash::items($user), 'type'));
        $this->actingAs($user)->delete("/trash/mail/{$mail->id}")->assertRedirect();
        $this->assertModelMissing($mail);
    }
}
