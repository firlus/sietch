<?php

namespace Tests\Feature\Mail;

use App\Mcp\Servers\SietchServer;
use App\Mcp\Tools\Mailboxes\SyncMailboxTool;
use App\Mcp\Tools\Mails\AddMailComment;
use App\Mcp\Tools\Mails\DeleteMailTool;
use App\Mcp\Tools\Mails\GetMail;
use App\Mcp\Tools\Mails\ListMails;
use App\Mcp\Tools\Mails\RestoreMailTool;
use App\Mcp\Tools\Mails\UpdateMailTool;
use App\Models\Mail;
use App\Models\Mailbox;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fakes\FakeMailClient;
use Tests\TestCase;

class McpMailToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_agents_list_read_file_and_trash_mail(): void
    {
        [$clients] = $this->fakeMail();
        $user = $this->workspaceUser();
        Mailbox::factory()->create(['user_id' => $user->id, 'name' => 'Privat', 'imap_host' => 'imap.example.test', 'imap_username' => 'me@example.test']);
        $server = $clients->for('imap.example.test', 'me@example.test');
        $server->deliver('INBOX', FakeMailClient::message('Bank <bank@example.test>', 'me@example.test', 'Kontoauszug', 'Ihr Auszug liegt bereit.'));
        $server->deliver('INBOX', FakeMailClient::message('shop@example.test', 'me@example.test', 'Angebot'));
        Project::factory()->create(['user_id' => $user->id, 'name' => 'Finanzen']);

        SietchServer::actingAs($user)->tool(SyncMailboxTool::class, ['mailbox' => 'Privat'])->assertOk()->assertSee('"new_mails":2');

        SietchServer::actingAs($user)->tool(ListMails::class, ['search' => 'konto'])->assertOk()->assertSee('Kontoauszug')->assertDontSee('Angebot');
        $mail = Mail::query()->where('subject', 'Kontoauszug')->sole();

        SietchServer::actingAs($user)->tool(GetMail::class, ['mail' => $mail->id])->assertOk()->assertSee('Ihr Auszug liegt bereit.');
        SietchServer::actingAs($user)->tool(UpdateMailTool::class, ['mail' => $mail->id, 'project_id' => 'Finanzen', 'is_read' => true])->assertOk()->assertSee('Finanzen');
        $this->assertSame('manual', $mail->refresh()->project_source);
        SietchServer::actingAs($user)->tool(ListMails::class, ['project' => 'Finanzen'])->assertOk()->assertSee('Kontoauszug');
        SietchServer::actingAs($user)->tool(ListMails::class, ['inbox' => true])->assertOk()->assertDontSee('Kontoauszug')->assertSee('Angebot');

        SietchServer::actingAs($user)->tool(AddMailComment::class, ['mail' => $mail->id, 'body' => 'Für die Steuer'])->assertOk();
        SietchServer::actingAs($user)->tool(DeleteMailTool::class, ['mail' => $mail->id])->assertOk();
        $this->assertSoftDeleted($mail);
        SietchServer::actingAs($user)->tool(RestoreMailTool::class, ['mail' => $mail->id])->assertOk();
        $this->assertNotSoftDeleted($mail);
    }
}
