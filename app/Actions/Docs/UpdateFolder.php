<?php

namespace App\Actions\Docs;

use App\Actions\Tags\SyncTags;
use App\Models\Doc;
use App\Models\DocFolder;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UpdateFolder
{
    public function __construct(private SyncTags $syncTags) {}

    /**
     * Rename or move a folder. Moving takes all subfolders and docs along
     * into the target project.
     *
     * @param  array<string, mixed>  $input
     */
    public function handle(Actor $actor, DocFolder $folder, array $input): DocFolder
    {
        $data = Validator::make($input, DocRules::updateFolder($actor->user))->validate();

        if (array_key_exists('parent_id', $data)) {
            $this->guardParent($folder, $data['parent_id']);
            if ($data['parent_id'] !== null) {
                $data['project_id'] = DocFolder::query()->whereKey($data['parent_id'])->value('project_id');
            }
        } elseif (array_key_exists('project_id', $data) && $folder->parent_id !== null
            && DocFolder::query()->whereKey($folder->parent_id)->value('project_id') !== $data['project_id']) {
            $data['parent_id'] = null;
        }

        $previousProjectId = $folder->project_id;

        DB::transaction(function () use ($folder, $data) {
            $folder->fill($data);
            if ($folder->isDirty('parent_id') && ! array_key_exists('position', $data)) {
                $folder->position = DocPositions::nextFolder($folder->user_id, $folder->project_id, $folder->parent_id);
            }
            $folder->save();

            if ($folder->wasChanged('project_id')) {
                $this->moveContents($folder);
            }
        });

        LiveUpdates::publish($actor->user->id, DocFolder::TYPE, $folder->id, 'updated', [$previousProjectId, $folder->project_id]);

        return $folder;
    }

    private function guardParent(DocFolder $folder, ?string $parentId): void
    {
        if ($parentId !== null && in_array($parentId, $folder->subtreeIds(), true)) {
            throw ValidationException::withMessages(['parent_id' => 'Ein Ordner kann nicht in sich selbst oder einen seiner Unterordner verschoben werden.']);
        }
    }

    /**
     * Subfolders and docs always share their folder's project.
     */
    private function moveContents(DocFolder $folder): void
    {
        $folderIds = $folder->subtreeIds(withTrashed: true);

        DocFolder::withTrashed()->whereIn('id', $folderIds)->update(['project_id' => $folder->project_id]);
        Doc::withTrashed()->whereIn('folder_id', $folderIds)->update(['project_id' => $folder->project_id]);

        Doc::withTrashed()->whereIn('folder_id', $folderIds)->get()
            ->each(fn (Doc $doc) => $this->syncTags->dropUnusable($doc));
    }
}
