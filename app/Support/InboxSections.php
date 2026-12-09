<?php

namespace App\Support;

use App\Http\Resources\DocFolderResource;
use App\Http\Resources\DocResource;
use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The entity-agnostic inbox: everything of a user that belongs to no project,
 * one section per entity type. A new entity type adds one entry to SECTIONS
 * (and one renderer on the inbox page).
 */
final class InboxSections
{
    /**
     * Section type => method building it.
     *
     * @var array<string, string>
     */
    private const SECTIONS = [
        'task' => 'tasks',
        'doc' => 'docs',
        'mail' => 'mails',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function for(User $user): array
    {
        return array_map(fn (string $method) => self::{$method}($user), array_values(self::SECTIONS));
    }

    /**
     * Number of inbox entries per section type, for the sidebar and the overview.
     *
     * @return array<string, int>
     */
    public static function counts(User $user): array
    {
        return [
            'task' => self::openTasks($user)->count(),
            'doc' => Doc::query()->ownedBy($user)->whereNull('project_id')->whereNull('folder_id')->count()
                + DocFolder::query()->ownedBy($user)->whereNull('project_id')->whereNull('parent_id')->count(),
            'mail' => MailListPage::query($user, ['inbox' => true], 'inbox')->distinct()->count('thread_key'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function tasks(User $user): array
    {
        return [
            'type' => 'task',
            'label' => 'Aufgaben',
            'items' => TaskListPage::tasks($user, ['inbox' => true]),
        ];
    }

    /**
     * Docs without a project: top-level folders (with the number of docs they
     * hold directly) and the docs outside any folder.
     *
     * @return array<string, mixed>
     */
    private static function docs(User $user): array
    {
        $folders = DocFolder::query()->ownedBy($user)->whereNull('project_id')->whereNull('parent_id')->withCount('docs')->orderBy('position')->get();
        $docs = Doc::query()->ownedBy($user)->whereNull('project_id')->whereNull('folder_id')->with('tags:id')->orderBy('position')->get();

        return [
            'type' => 'doc',
            'label' => 'Docs',
            'folders' => $folders->map(fn (DocFolder $folder) => [...DocFolderResource::make($folder)->resolve(), 'doc_count' => $folder->docs_count])->all(),
            'items' => DocResource::collection($docs)->resolve(),
        ];
    }

    /**
     * Conversations without a project that still wait in the mail inbox.
     *
     * @return array<string, mixed>
     */
    private static function mails(User $user): array
    {
        return [
            'type' => 'mail',
            'label' => 'Mails',
            'items' => MailListPage::threads($user, ['inbox' => true], 'inbox', 100)['data'],
        ];
    }

    /**
     * @return Builder<Task>
     */
    private static function openTasks(User $user): Builder
    {
        return Task::query()->ownedBy($user)->open()->whereNull('project_id')->whereNull('parent_id');
    }
}
