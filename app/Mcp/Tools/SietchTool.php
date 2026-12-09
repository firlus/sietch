<?php

namespace App\Mcp\Tools;

use App\Http\Resources\DocResource;
use App\Http\Resources\TaskResource;
use App\Models\Contracts\Linkable;
use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Mail;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use App\Support\Actor;
use App\Support\Entities;
use App\Support\TaskFilters;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Passport\Client;

/**
 * Shared helpers for all Sietch MCP tools: the acting agent, lookups scoped
 * to the token's user, and consistent JSON output.
 */
abstract class SietchTool extends Tool
{
    protected function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /**
     * The agent acting for the token's user, labelled with the MCP client's name.
     */
    protected function actor(Request $request): Actor
    {
        $user = $this->user($request);
        $clientId = $user->currentAccessToken()?->oauth_client_id;
        $clientName = $clientId ? Client::query()->whereKey($clientId)->value('name') : null;

        return Actor::agent($user, $clientName ?: 'MCP-Client', $clientId ? (string) $clientId : null);
    }

    /**
     * Resolve a task by ULID or exact title. Ambiguous titles fail with the candidates.
     */
    protected function findTask(User $user, mixed $reference, bool $withTrashed = false): Task
    {
        if (! is_string($reference) && ! is_int($reference)) {
            throw ValidationException::withMessages(['task' => 'Gib die ULID oder den exakten Titel einer Aufgabe an.']);
        }

        return Task::resolve($user, (string) $reference, $withTrashed);
    }

    /**
     * Resolve a project by ID or by exact name (case-insensitive).
     */
    protected function findProject(User $user, mixed $reference): Project
    {
        $reference = (string) $reference;
        $project = Project::query()->ownedBy($user)->whereKey($reference)->first()
            ?? Project::query()->ownedBy($user)->whereRaw('lower(name) = ?', [mb_strtolower($reference)])->first();

        if ($project === null) {
            throw ValidationException::withMessages(['project' => "Kein Projekt „{$reference}“ gefunden. Rufe projects_list auf, um IDs zu sehen."]);
        }

        return $project;
    }

    /**
     * Resolve a mail by ULID.
     */
    protected function findMail(User $user, mixed $reference, bool $withTrashed = false): Mail
    {
        $query = $withTrashed ? Mail::withTrashed() : Mail::query();
        $mail = $query->ownedBy($user)->whereKey((string) $reference)->first();
        if ($mail === null) {
            throw ValidationException::withMessages(['mail' => "Keine Mail „{$reference}“ gefunden. Rufe mails_list auf, um IDs zu sehen."]);
        }

        return $mail;
    }

    /**
     * A mail for agents: header, assignment and state; the body only on request.
     *
     * @return array<string, mixed>
     */
    protected function presentMail(Mail $mail, bool $withBody = false, bool $withHtml = false): array
    {
        return [
            'id' => $mail->id,
            'subject' => $mail->linkTitle(),
            'from' => ['name' => $mail->from_name, 'email' => $mail->from_email],
            'to' => $mail->to ?? [],
            'cc' => $mail->cc ?? [],
            'date' => $mail->date?->toIso8601String(),
            'direction' => $mail->direction,
            'mailbox' => $mail->mailbox?->name,
            'project_id' => $mail->project_id,
            'project_path' => $mail->project_id ? \App\Support\ProjectPaths::path($mail->user_id, $mail->project_id) : null,
            'project_source' => $mail->project_source,
            'tags' => $mail->tags()->pluck('name')->all(),
            'is_read' => $mail->is_read,
            'is_archived' => $mail->is_archived,
            'thread_key' => $mail->thread_key,
            'snippet' => $mail->snippet,
            'has_attachments' => $mail->has_attachments,
            'url' => url($mail->linkUrl()),
            ...($withBody ? ['text' => $mail->text_body ?? Mail::snippetFor(null, $mail->html_body)] : []),
            ...($withHtml ? ['html' => $mail->html_body] : []),
        ];
    }

    /**
     * Resolve a mailbox by ID, exact display name or address (case-insensitive).
     */
    protected function findMailbox(User $user, mixed $reference): Mailbox
    {
        $reference = (string) $reference;
        $mailbox = Mailbox::query()->ownedBy($user)->whereKey($reference)->first()
            ?? Mailbox::query()->ownedBy($user)->where(fn ($query) => $query->whereRaw('lower(name) = ?', [mb_strtolower($reference)])->orWhereRaw('lower(email) = ?', [mb_strtolower($reference)]))->first();

        if ($mailbox === null) {
            throw ValidationException::withMessages(['mailbox' => "Kein Postfach „{$reference}“ gefunden. Rufe mailboxes_list auf, um IDs zu sehen."]);
        }

        return $mailbox;
    }

    /**
     * A mailbox for agents: settings and sync state, never passwords.
     *
     * @return array<string, mixed>
     */
    protected function presentMailbox(Mailbox $mailbox): array
    {
        return [
            'id' => $mailbox->id,
            'name' => $mailbox->name,
            'email' => $mailbox->email,
            'from_name' => $mailbox->from_name,
            'imap' => ['host' => $mailbox->imap_host, 'port' => $mailbox->imap_port, 'encryption' => $mailbox->imap_encryption, 'username' => $mailbox->imap_username],
            'smtp' => ['host' => $mailbox->smtp_host, 'port' => $mailbox->smtp_port, 'encryption' => $mailbox->smtp_encryption, 'username' => $mailbox->smtp_username ?: $mailbox->imap_username],
            'default_project_id' => $mailbox->project_id,
            'sync_enabled' => $mailbox->sync_enabled,
            'last_synced_at' => $mailbox->last_synced_at?->toIso8601String(),
            'last_error' => $mailbox->last_error,
        ];
    }

    protected function findTag(User $user, mixed $reference): Tag
    {
        $reference = (string) $reference;
        $tag = Tag::query()->ownedBy($user)->whereKey($reference)->first()
            ?? Tag::query()->ownedBy($user)->whereRaw('lower(name) = ?', [mb_strtolower($reference)])->first();

        if ($tag === null) {
            throw ValidationException::withMessages(['tag' => "Kein Label „{$reference}“ gefunden. Rufe tags_list auf, um IDs zu sehen."]);
        }

        return $tag;
    }

    /**
     * Accept project IDs or names in a project_id argument.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function resolveProjectArgument(User $user, array $input, string $key = 'project_id'): array
    {
        if (isset($input[$key]) && is_string($input[$key]) && $input[$key] !== '') {
            $input[$key] = $this->findProject($user, $input[$key])->id;
        }

        return $input;
    }

    /**
     * Accept tag IDs or names in a tag_ids argument.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function resolveTagArgument(User $user, array $input): array
    {
        if (isset($input['tag_ids']) && is_array($input['tag_ids'])) {
            $input['tag_ids'] = array_map(fn ($reference) => $this->findTag($user, $reference)->id, $input['tag_ids']);
        }

        return $input;
    }

    /**
     * A task as agents see it: the resource plus readable project path and tag names.
     *
     * @return array<string, mixed>
     */
    protected function presentTask(Task $task): array
    {
        $task = TaskFilters::withListData(Task::withTrashed()->whereKey($task->id))->with('tags:id,name')->firstOrFail();
        $data = TaskResource::make($task)->resolve();
        $data['project_path'] = $task->project_id ? ProjectPaths::for($task->user_id)[$task->project_id] ?? null : null;
        $data['tags'] = $task->tags->pluck('name')->values()->all();
        $data['url'] = url('/tasks/all?open='.$task->id);

        return $data;
    }

    /**
     * Resolve a doc by ULID or exact title (case-insensitive). Ambiguous titles fail with the candidates.
     */
    protected function findDoc(User $user, mixed $reference, bool $withTrashed = false): Doc
    {
        $reference = trim((string) $reference);
        $query = fn () => Doc::query()->when($withTrashed, fn ($inner) => $inner->withTrashed())->ownedBy($user);
        $doc = $query()->whereKey(strtolower($reference))->first();
        if ($doc !== null) {
            return $doc;
        }

        $matches = $query()->whereRaw('lower(title) = ?', [mb_strtolower($reference)])->limit(5)->get();
        if ($matches->count() === 1) {
            return $matches->first();
        }
        if ($matches->count() > 1) {
            $candidates = $matches->map(fn (Doc $doc) => $doc->id.' ('.(Entities::present($doc)['subtitle'] ?? 'Eingang').')')->implode(', ');

            throw ValidationException::withMessages(['doc' => "Mehrere Docs heißen „{$reference}“: {$candidates}. Nutze die ULID."]);
        }

        throw ValidationException::withMessages(['doc' => "Kein Doc „{$reference}“ gefunden. Rufe docs_list auf, um IDs zu sehen."]);
    }

    /**
     * Resolve a folder by ULID or exact name (case-insensitive, must be unique).
     */
    protected function findFolder(User $user, mixed $reference): DocFolder
    {
        $reference = trim((string) $reference);
        $folder = DocFolder::query()->ownedBy($user)->whereKey(strtolower($reference))->first();
        if ($folder !== null) {
            return $folder;
        }

        $matches = DocFolder::query()->ownedBy($user)->whereRaw('lower(name) = ?', [mb_strtolower($reference)])->limit(5)->get();
        if ($matches->count() === 1) {
            return $matches->first();
        }

        throw ValidationException::withMessages(['folder' => $matches->isEmpty()
            ? "Kein Ordner „{$reference}“ gefunden. Rufe folders_list auf, um IDs zu sehen."
            : "Mehrere Ordner heißen „{$reference}“: {$matches->pluck('id')->implode(', ')}. Nutze die ULID."]);
    }

    /**
     * Resolve any linkable entity: "task:ULID", "doc:ULID", "project:ULID" (each also with an
     * exact title instead of the ULID), or a bare doc title, project name or task title.
     *
     * @return Model&Linkable
     */
    protected function findEntity(User $user, mixed $reference): Linkable
    {
        $reference = trim((string) $reference);

        if (preg_match('/^(\w+):(.+)$/u', $reference, $matches) && Entities::isType($matches[1])) {
            return match ($matches[1]) {
                'task' => $this->findTask($user, $matches[2]),
                'doc' => $this->findDoc($user, $matches[2]),
                'project' => $this->findProject($user, $matches[2]),
                'mail' => $this->findMail($user, $matches[2]),
            };
        }
        foreach (['doc' => fn () => $this->findDoc($user, $reference), 'project' => fn () => $this->findProject($user, $reference), 'task' => fn () => $this->findTask($user, $reference)] as $resolve) {
            try {
                return $resolve();
            } catch (ValidationException $exception) {
                if (str_starts_with((string) collect($exception->errors())->flatten()->first(), 'Mehrere')) {
                    throw $exception;
                }
            }
        }

        throw ValidationException::withMessages(['entity' => "Nichts gefunden für „{$reference}“. Nutze task:ULID, doc:ULID, project:ULID oder einen exakten Titel."]);
    }

    /**
     * A doc as agents see it.
     *
     * @return array<string, mixed>
     */
    protected function presentDoc(Doc $doc, bool $withBody = false): array
    {
        $doc->loadMissing(['tags:id,name', 'folder'])->loadCount('comments');
        $resource = DocResource::make($doc);
        $data = ($withBody ? $resource->withBody() : $resource)->resolve();
        $data['project_path'] = $doc->project_id ? ProjectPaths::for($doc->user_id)[$doc->project_id] ?? null : null;
        $data['folder_path'] = $doc->folder ? implode(' / ', $doc->folder->pathNames()) : null;
        $data['tags'] = $doc->tags->pluck('name')->values()->all();
        $data['url'] = url('/docs/'.$doc->id);

        return $data;
    }

    /**
     * @param  array<string, mixed>|array<int, mixed>  $data
     */
    protected function json(array $data): Response
    {
        return Response::json($data);
    }
}
