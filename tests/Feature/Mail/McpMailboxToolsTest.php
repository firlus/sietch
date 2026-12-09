<?php

namespace Tests\Feature\Mail;

use App\Mcp\Servers\SietchServer;
use App\Mcp\Tools\Mailboxes\CreateMailboxTool;
use App\Mcp\Tools\Mailboxes\DeleteMailboxTool;
use App\Mcp\Tools\Mailboxes\ListMailboxes;
use App\Mcp\Tools\Mailboxes\UpdateMailboxTool;
use App\Models\Mailbox;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class McpMailboxToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_agents_manage_mailboxes_without_ever_seeing_passwords(): void
    {
        [$clients] = $this->fakeMail();
        $user = $this->workspaceUser();
        Project::factory()->create(['user_id' => $user->id, 'name' => 'Steuer']);

        SietchServer::actingAs($user)->tool(CreateMailboxTool::class, [
            'name' => 'Privat',
            'email' => 'me@example.test',
            'imap_host' => 'imap.example.test',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'imap_username' => 'me@example.test',
            'imap_password' => 'geheim',
            'smtp_host' => 'smtp.example.test',
            'smtp_port' => 465,
            'smtp_encryption' => 'ssl',
            'default_project' => 'Steuer',
        ])->assertOk()->assertSee('Privat')->assertDontSee('geheim');

        $mailbox = Mailbox::query()->sole();
        $this->assertSame(Project::query()->where('name', 'Steuer')->value('id'), $mailbox->project_id);

        SietchServer::actingAs($user)->tool(ListMailboxes::class)->assertOk()->assertSee('me@example.test')->assertDontSee('geheim');
        SietchServer::actingAs($user)->tool(UpdateMailboxTool::class, ['mailbox' => 'Privat', 'name' => 'Zuhause', 'default_project' => null])->assertOk()->assertSee('Zuhause');
        $this->assertNull($mailbox->refresh()->project_id);

        $clients->for('imap.example.test', 'me@example.test')->failing = true;
        SietchServer::actingAs($user)->tool(UpdateMailboxTool::class, ['mailbox' => 'Zuhause', 'imap_password' => 'neu'])->assertHasErrors();
        $this->assertSame('geheim', $mailbox->refresh()->imap_password);

        SietchServer::actingAs($user)->tool(DeleteMailboxTool::class, ['mailbox' => 'Zuhause'])->assertOk();
        $this->assertSame(0, Mailbox::query()->count());
    }
}
