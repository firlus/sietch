<?php

namespace App\Mcp\Tools;

use App\Http\Resources\TaskResource;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use App\Support\Actor;
use App\Support\TaskFilters;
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
     * Resolve a task by ULID, "TSK-12", "#12" or "12".
     */
    protected function findTask(User $user, mixed $reference, bool $withTrashed = false): Task
    {
        $task = is_string($reference) || is_int($reference)
            ? Task::query()->when($withTrashed, fn ($query) => $query->withTrashed())->ownedBy($user)->whereReference((string) $reference)->first()
            : null;

        if ($task === null) {
            throw ValidationException::withMessages(['task' => "Keine Aufgabe „{$reference}“ gefunden. Nutze die ULID oder den Schlüssel wie TSK-12."]);
        }

        return $task;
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
        $data['url'] = url('/tasks/all?open='.$task->key);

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
