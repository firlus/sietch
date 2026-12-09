<?php

namespace App\Mcp\Tools\Mails;

use App\Mcp\Tools\SietchTool;
use App\Models\Mail;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('mails_list')]
#[Description('List mails, newest first. Filters: mailbox, project (includes subprojects), inbox (only mails without project), unread, archived (default false = only the inbox; true = only archived), search (subject, sender, preview), from (sender address part). Returns headers and a preview; use mails_get for the text.')]
#[IsReadOnly]
class ListMails extends SietchTool
{
    public function handle(Request $request): Response
    {
        $user = $this->user($request);
        $query = Mail::query()->ownedBy($user)->with('mailbox')->latest('date');

        if ($request->get('mailbox') !== null) {
            $query->where('mailbox_id', $this->findMailbox($user, $request->get('mailbox'))->id);
        }
        if ($request->get('project') !== null) {
            $query->inProject($this->findProject($user, $request->get('project')));
        }
        if ($request->get('inbox')) {
            $query->whereNull('project_id');
        }
        if ($request->get('unread')) {
            $query->where('is_read', false);
        }
        if ($request->get('direction') !== null) {
            $query->where('direction', $request->get('direction') === 'out' ? 'out' : 'in');
        }
        $archived = $request->get('archived');
        if ($archived !== 'any') {
            $query->where('is_archived', $archived === true || $archived === 'true');
        }
        if (($search = trim((string) $request->get('search'))) !== '') {
            $query->where(fn ($inner) => $inner->whereLike('subject', "%{$search}%")->orWhereLike('from_name', "%{$search}%")->orWhereLike('from_email', "%{$search}%")->orWhereLike('snippet', "%{$search}%"));
        }
        if (($from = trim((string) $request->get('from'))) !== '') {
            $query->whereLike('from_email', "%{$from}%");
        }

        $limit = min(max((int) ($request->get('limit') ?? 30), 1), 100);

        return $this->json(['mails' => $query->limit($limit)->get()->map(fn (Mail $mail) => $this->presentMail($mail))->all()]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mailbox' => $schema->string()->description('Mailbox ID, display name or address.'),
            'project' => $schema->string()->description('Project ID or exact name; includes subprojects.'),
            'inbox' => $schema->boolean()->description('Only mails without a project.'),
            'unread' => $schema->boolean(),
            'archived' => $schema->string()->enum(['false', 'true', 'any'])->description('Default false (only inbox mail).'),
            'direction' => $schema->string()->enum(['in', 'out']),
            'search' => $schema->string(),
            'from' => $schema->string(),
            'limit' => $schema->integer()->description('1–100, default 30.'),
        ];
    }
}
