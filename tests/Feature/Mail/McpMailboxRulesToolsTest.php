<?php

namespace Tests\Feature\Mail;

use App\Mcp\Servers\SietchServer;
use App\Mcp\Tools\MailboxRules\ApplyMailboxRulesTool;
use App\Mcp\Tools\MailboxRules\CreateMailboxRuleTool;
use App\Mcp\Tools\MailboxRules\DeleteMailboxRuleTool;
use App\Mcp\Tools\MailboxRules\ListMailboxRules;
use App\Mcp\Tools\MailboxRules\MoveMailboxRuleTool;
use App\Mcp\Tools\MailboxRules\UpdateMailboxRuleTool;
use App\Models\Mail;
use App\Models\Mailbox;
use App\Models\MailboxRule;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class McpMailboxRulesToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_agents_manage_and_apply_mailbox_rules(): void
    {
        $user = $this->workspaceUser();
        $mailbox = Mailbox::factory()->create(['user_id' => $user->id, 'name' => 'Privat']);
        Project::factory()->create(['user_id' => $user->id, 'name' => 'Foo']);
        $accounting = Project::factory()->create(['user_id' => $user->id, 'name' => 'Accounting']);
        $mail = Mail::factory()->create(['mailbox_id' => $mailbox->id, 'from_email' => 'foo@bar.de', 'to' => [['name' => null, 'email' => 'invoice@firlus.dev']]]);

        SietchServer::actingAs($user)->tool(CreateMailboxRuleTool::class, ['mailbox' => 'Privat', 'field' => 'to', 'pattern' => 'invoice@firlus.dev', 'project' => 'Accounting'])->assertOk();
        SietchServer::actingAs($user)->tool(CreateMailboxRuleTool::class, ['mailbox' => 'Privat', 'field' => 'from', 'pattern' => 'foo@bar.de', 'project' => 'Foo'])->assertOk();
        [$toRule, $fromRule] = $mailbox->rules()->get()->all();

        SietchServer::actingAs($user)->tool(MoveMailboxRuleTool::class, ['rule' => $fromRule->id, 'before' => $toRule->id])->assertOk();
        SietchServer::actingAs($user)->tool(ListMailboxRules::class, ['mailbox' => 'Privat'])->assertOk()->assertSee('"priority":1,"field":"from"');

        SietchServer::actingAs($user)->tool(ApplyMailboxRulesTool::class, ['mailbox' => 'Privat'])->assertOk()->assertSee('"reassigned":1');
        $this->assertSame('Foo', $mail->refresh()->project->name);

        SietchServer::actingAs($user)->tool(UpdateMailboxRuleTool::class, ['rule' => $fromRule->id, 'pattern' => 'nobody@bar.de'])->assertOk();
        SietchServer::actingAs($user)->tool(ApplyMailboxRulesTool::class, ['mailbox' => 'Privat'])->assertOk();
        $this->assertSame($accounting->id, $mail->refresh()->project_id);

        SietchServer::actingAs($user)->tool(UpdateMailboxRuleTool::class, ['rule' => $fromRule->id, 'pattern' => 'not an address'])->assertHasErrors();
        SietchServer::actingAs($user)->tool(DeleteMailboxRuleTool::class, ['rule' => $fromRule->id])->assertOk();
        $this->assertSame(1, MailboxRule::query()->count());
    }
}
