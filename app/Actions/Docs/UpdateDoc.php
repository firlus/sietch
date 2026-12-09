<?php

namespace App\Actions\Docs;

use App\Actions\Links\SyncMentions;
use App\Actions\Tags\SyncTags;
use App\Models\Activity;
use App\Models\Doc;
use App\Models\DocFolder;
use App\Models\Project;
use App\Models\Tag;
use App\Support\Actor;
use App\Support\LiveUpdates;
use App\Support\Mentions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class UpdateDoc
{
    /**
     * Body edits are autosaved; at most one history entry per actor in this window.
     */
    public const BODY_HISTORY_MINUTES = 10;

    public function __construct(private SyncTags $syncTags, private SyncMentions $syncMentions) {}

    /**
     * Change title, body, project, folder, position or tags. Moving into a
     * folder takes the folder's project; moving to another project leaves a
     * folder that does not belong to it.
     *
     * @param  array<string, mixed>  $input
     */
    public function handle(Actor $actor, Doc $doc, array $input): Doc
    {
        $data = Validator::make($input, DocRules::updateDoc($actor->user))->validate();
        $tagIds = array_key_exists('tag_ids', $data) ? $data['tag_ids'] : null;
        unset($data['tag_ids']);
        if (array_key_exists('body', $data)) {
            $data['body'] = (string) Mentions::normalize($actor->user, (string) $data['body']);
        }

        if (! empty($data['folder_id'])) {
            $data['project_id'] = DocFolder::query()->whereKey($data['folder_id'])->value('project_id');
        } elseif (array_key_exists('project_id', $data) && ! array_key_exists('folder_id', $data) && $doc->folder_id !== null) {
            $folderProject = DocFolder::query()->whereKey($doc->folder_id)->value('project_id');
            if ($folderProject !== $data['project_id']) {
                $data['folder_id'] = null;
            }
        }

        $before = ['title' => $doc->title, 'project_id' => $doc->project_id, 'folder_id' => $doc->folder_id, 'body' => $doc->body];
        $beforeTagIds = $doc->tags()->pluck('tags.id')->all();

        DB::transaction(function () use ($actor, $doc, $data, $tagIds, $before, $beforeTagIds) {
            $doc->fill($data);
            if ($doc->isDirty('folder_id') && ! array_key_exists('position', $data)) {
                $doc->position = DocPositions::next($doc->user_id, $doc->project_id, $doc->folder_id);
            }
            $doc->save();

            if ($doc->wasChanged('project_id')) {
                $this->syncTags->dropUnusable($doc);
            }
            if ($tagIds !== null) {
                $this->syncTags->handle($doc, $tagIds);
            }
            if (array_key_exists('body', $data)) {
                $this->syncMentions->handle($actor, $doc, 'body', $doc->body);
            }

            $changes = [];
            if ($before['title'] !== $doc->title) {
                $changes['title'] = ['from' => $before['title'], 'to' => $doc->title];
            }
            if ($before['project_id'] !== $doc->project_id) {
                $changes['project_id'] = ['from' => self::projectName($before['project_id']), 'to' => self::projectName($doc->project_id)];
            }
            if ($before['folder_id'] !== $doc->folder_id) {
                $changes['folder_id'] = ['from' => self::folderName($before['folder_id']), 'to' => self::folderName($doc->folder_id)];
            }
            $afterTagIds = $doc->tags()->pluck('tags.id')->all();
            if (array_diff($beforeTagIds, $afterTagIds) !== [] || array_diff($afterTagIds, $beforeTagIds) !== []) {
                $changes['tags'] = ['from' => self::tagNames($beforeTagIds), 'to' => self::tagNames($afterTagIds)];
            }
            if ($before['body'] !== $doc->body && ($changes !== [] || ! $this->recentlyRecordedBody($actor, $doc))) {
                $changes['body'] = ['from' => null, 'to' => null];
            }

            if ($changes !== []) {
                $doc->recordActivity($actor, 'updated', $changes);
            }
        });

        $afterTagIds = $doc->tags()->pluck('tags.id')->all();
        LiveUpdates::publish($actor->user->id, Doc::TYPE, $doc->id, 'updated', [$before['project_id'], $doc->project_id], [...$beforeTagIds, ...$afterTagIds]);

        return $doc;
    }

    private function recentlyRecordedBody(Actor $actor, Doc $doc): bool
    {
        return Activity::query()
            ->where('subject_type', Doc::TYPE)
            ->where('subject_id', $doc->id)
            ->where('event', 'updated')
            ->where('actor_type', $actor->type->value)
            ->where('actor_name', $actor->name)
            ->where('created_at', '>=', now()->subMinutes(self::BODY_HISTORY_MINUTES))
            ->get(['changes'])
            ->contains(fn (Activity $activity) => array_key_exists('body', $activity->changes ?? []));
    }

    public static function projectName(?string $projectId): ?string
    {
        return $projectId ? Project::withTrashed()->whereKey($projectId)->value('name') : null;
    }

    public static function folderName(?string $folderId): ?string
    {
        return $folderId ? DocFolder::withTrashed()->whereKey($folderId)->value('name') : null;
    }

    /**
     * @param  array<int, string>  $tagIds
     * @return array<int, string>
     */
    public static function tagNames(array $tagIds): array
    {
        return Tag::query()->whereIn('id', $tagIds)->orderBy('name')->pluck('name')->all();
    }
}
