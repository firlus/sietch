<?php

namespace Tests\Feature\Mail;

use App\Mcp\Servers\SietchServer;
use App\Mcp\Tools\Mails\ForwardMailTool;
use App\Mcp\Tools\Mails\ReplyMailTool;
use App\Mcp\Tools\Mails\SendMailTool;
use App\Models\Mail;
use App\Models\Mailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class McpSendMailToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_agents_send_reply_and_forward_without_delay(): void
    {
        Storage::fake('local');
        [, $smtp] = $this->fakeMail();
        $user = $this->workspaceUser();
        $mailbox = Mailbox::factory()->create(['user_id' => $user->id, 'name' => 'Privat', 'email' => 'me@example.test']);
        $source = Mail::factory()->create(['mailbox_id' => $mailbox->id, 'subject' => 'Termin', 'from_email' => 'anna@example.test', 'message_id' => 'abc@example.test', 'thread_key' => 'abc@example.test', 'text_body' => 'Passt Freitag?']);

        SietchServer::actingAs($user)->tool(SendMailTool::class, ['mailbox' => 'Privat', 'to' => ['bob@example.test'], 'subject' => 'Hallo', 'body' => 'Hi'])->assertOk()->assertSee('"send_status":"sent"');
        SietchServer::actingAs($user)->tool(ReplyMailTool::class, ['mail' => $source->id, 'body' => 'Ja, passt.'])->assertOk()->assertSee('Re: Termin');
        SietchServer::actingAs($user)->tool(ForwardMailTool::class, ['mail' => $source->id, 'to' => ['carl@example.test']])->assertOk()->assertSee('Fwd: Termin');

        $this->assertCount(3, $smtp->sent);
        $this->assertSame('anna@example.test', $smtp->sent[1]['message']->getTo()[0]->getAddress());
        $this->assertStringStartsWith("Ja, passt.\n\nAm ", $smtp->sent[1]['message']->getTextBody());
        $this->assertSame('abc@example.test', Mail::query()->where('subject', 'Re: Termin')->value('thread_key'));

        SietchServer::actingAs($user)->tool(SendMailTool::class, ['mailbox' => 'Privat', 'to' => ['kaputt'], 'subject' => 'x', 'body' => 'y'])->assertHasErrors();
    }
}
