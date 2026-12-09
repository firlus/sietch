<?php

namespace Tests\Feature\Mail;

use App\Models\Mail;
use App\Models\Mailbox;
use App\Models\MailboxRule;
use App\Models\Project;
use App\Models\User;
use App\Support\MailProjectResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailProjectResolverTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Mailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->workspaceUser();
        $this->mailbox = Mailbox::factory()->create(['user_id' => $this->user->id]);
    }

    private function project(string $name, array $attributes = []): Project
    {
        return Project::factory()->create(['user_id' => $this->user->id, 'name' => $name, ...$attributes]);
    }

    private function rule(string $field, string $pattern, Project $project, float $position): MailboxRule
    {
        return MailboxRule::factory()->create(['mailbox_id' => $this->mailbox->id, 'field' => $field, 'pattern' => $pattern, 'project_id' => $project->id, 'position' => $position]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{project_id: string|null, source: string|null}
     */
    private function resolve(array $attributes): array
    {
        $mail = Mail::factory()->make(['mailbox_id' => $this->mailbox->id, 'user_id' => $this->user->id, 'to' => [], 'cc' => [], 'delivered_to' => [], ...$attributes]);

        return (new MailProjectResolver)->resolve($this->mailbox, $mail);
    }

    public function test_exact_addresses_and_domains_match_case_insensitively(): void
    {
        $foo = $this->project('Foo');
        $bar = $this->project('Bar');
        $this->rule('from', 'foo@bar.de', $foo, 1);
        $this->rule('from', '*@example.org', $bar, 2);

        $this->assertSame(['project_id' => $foo->id, 'source' => 'rule'], $this->resolve(['from_email' => 'Foo@BAR.de']));
        $this->assertSame($bar->id, $this->resolve(['from_email' => 'anyone@example.org'])['project_id']);
        $this->assertNull($this->resolve(['from_email' => 'other@bar.de'])['project_id']);
        $this->assertNull($this->resolve(['from_email' => 'x@notexample.org'])['project_id']);
    }

    public function test_recipient_rules_check_to_cc_and_delivered_to(): void
    {
        $accounting = $this->project('Accounting');
        $this->rule('to', 'invoice@firlus.dev', $accounting, 1);

        $this->assertSame($accounting->id, $this->resolve(['from_email' => 'a@b.de', 'to' => [['name' => null, 'email' => 'invoice@firlus.dev']]])['project_id']);
        $this->assertSame($accounting->id, $this->resolve(['from_email' => 'a@b.de', 'cc' => [['name' => null, 'email' => 'Invoice@firlus.dev']]])['project_id']);
        $this->assertSame($accounting->id, $this->resolve(['from_email' => 'a@b.de', 'delivered_to' => ['invoice@firlus.dev']])['project_id']);
        $this->assertNull($this->resolve(['from_email' => 'invoice@firlus.dev'])['project_id']);
    }

    public function test_the_first_matching_rule_wins(): void
    {
        $foo = $this->project('Foo');
        $accounting = $this->project('Accounting');
        $first = $this->rule('from', 'foo@bar.de', $foo, 1);
        $this->rule('to', 'invoice@firlus.dev', $accounting, 2);
        $mail = ['from_email' => 'foo@bar.de', 'to' => [['name' => null, 'email' => 'invoice@firlus.dev']]];

        $this->assertSame($foo->id, $this->resolve($mail)['project_id']);

        $first->update(['position' => 3]);
        $this->assertSame($accounting->id, $this->resolve($mail)['project_id']);
    }

    public function test_archived_projects_are_skipped_and_fallbacks_apply(): void
    {
        $archived = $this->project('Alt', ['archived_at' => now()]);
        $default = $this->project('Standard');
        $this->rule('from', 'foo@bar.de', $archived, 1);

        $this->assertSame(['project_id' => null, 'source' => null], $this->resolve(['from_email' => 'foo@bar.de']));

        $this->mailbox->update(['project_id' => $default->id]);
        $this->assertSame(['project_id' => $default->id, 'source' => 'mailbox'], $this->resolve(['from_email' => 'foo@bar.de']));
    }
}
