<?php

namespace App\Support;

use App\Actions\Tasks\DeleteTask;
use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Mail;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The trash: deleted tasks, docs, folders and mails. Items deleted together with a
 * parent share its deletion time and are listed (and restored or purged) only
 * through that root.
 */
final class Trash
{
    public const DAYS = 30;

    /**
     * @var array<string, class-string<Model>>
     */
    public const TYPES = ['task' => Task::class, 'doc' => Doc::class, 'doc_folder' => DocFolder::class, 'mail' => Mail::class];

    /**
     * Roots in the trash, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function items(User $user): array
    {
        $tasks = Task::onlyTrashed()->ownedBy($user)->get();
        $folders = DocFolder::onlyTrashed()->ownedBy($user)->get();
        $docs = Doc::onlyTrashed()->ownedBy($user)->get();
        $items = [];

        foreach ($tasks as $task) {
            if (self::deletedWith($task->parent_id, $tasks, $task)) {
                continue;
            }
            $items[] = self::present('task', $task, $task->title, $task->project_id ? ProjectPaths::path($user->id, $task->project_id) : 'Eingang', count(self::members($task)) - 1);
        }
        foreach ($folders as $folder) {
            if (self::deletedWith($folder->parent_id, $folders, $folder)) {
                continue;
            }
            $items[] = self::present('doc_folder', $folder, $folder->name, ProjectPaths::path($user->id, $folder->project_id) ?? 'Eingang', count(self::members($folder)) - 1);
        }
        foreach ($docs as $doc) {
            if (self::deletedWith($doc->folder_id, $folders, $doc)) {
                continue;
            }
            $items[] = self::present('doc', $doc, $doc->title, ProjectPaths::path($user->id, $doc->project_id) ?? 'Eingang', 0);
        }

        foreach (Mail::onlyTrashed()->ownedBy($user)->with('mailbox')->get() as $mail) {
            $items[] = self::present('mail', $mail, $mail->linkTitle(), ($mail->from_name ?: $mail->from_email).' · '.$mail->mailbox?->name, 0);
        }

        usort($items, fn (array $a, array $b) => strcmp($b['deleted_at'], $a['deleted_at']));

        return $items;
    }

    public static function find(User $user, string $type, string $id): ?Model
    {
        $class = self::TYPES[$type] ?? null;

        return $class ? $class::onlyTrashed()->where('user_id', $user->id)->whereKey($id)->first() : null;
    }

    /**
     * The root and everything trashed together with it, children first.
     *
     * @return array<int, Model>
     */
    public static function members(Model $root): array
    {
        $deletedAt = $root->getAttribute('deleted_at');

        if ($root instanceof Task) {
            $ids = array_reverse(DeleteTask::subtreeIds($root, withTrashed: true));

            return Task::onlyTrashed()->whereIn('id', $ids)->where('deleted_at', $deletedAt)->get()
                ->sortBy(fn (Task $task) => array_search($task->id, $ids, true))->values()->all();
        }
        if ($root instanceof DocFolder) {
            $folderIds = DocFolder::onlyTrashed()->whereIn('id', $root->subtreeIds(withTrashed: true))->where('deleted_at', $deletedAt)->pluck('id')->all();
            $docs = Doc::onlyTrashed()->whereIn('folder_id', $folderIds)->where('deleted_at', $deletedAt)->get()->all();
            $folders = DocFolder::onlyTrashed()->whereIn('id', array_reverse($folderIds))->get()
                ->sortBy(fn (DocFolder $folder) => array_search($folder->id, array_reverse($folderIds), true))->values()->all();

            return [...$docs, ...$folders];
        }

        return [$root];
    }

    /**
     * @param  Collection<int, Model>  $candidates
     */
    private static function deletedWith(?string $parentId, Collection $candidates, Model $child): bool
    {
        if ($parentId === null) {
            return false;
        }
        $parent = $candidates->firstWhere('id', $parentId);

        return $parent !== null && $parent->getAttribute('deleted_at')?->equalTo($child->getAttribute('deleted_at'));
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(string $type, Model $entity, string $title, ?string $subtitle, int $included): array
    {
        /** @var Carbon $deletedAt */
        $deletedAt = $entity->getAttribute('deleted_at');

        return [
            'type' => $type,
            'id' => $entity->getKey(),
            'title' => $title,
            'subtitle' => $subtitle,
            'included' => $included,
            'deleted_at' => $deletedAt->toIso8601String(),
            'purge_at' => $deletedAt->copy()->addDays(self::DAYS)->toIso8601String(),
        ];
    }
}
