<?php

namespace App\Actions\Docs;

use App\Actions\Tags\SyncTags;
use App\Models\Doc;
use App\Models\DocFolder;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CreateDoc
{
    public function __construct(private SyncTags $syncTags) {}

    /**
     * Create a doc. A doc in a folder always takes the folder's project.
     *
     * @param  array<string, mixed>  $input
     */
    public function handle(Actor $actor, array $input): Doc
    {
        $data = Validator::make($input, DocRules::createDoc($actor->user))->validate();
        $tagIds = $data['tag_ids'] ?? [];
        unset($data['tag_ids']);
        $data['body'] = (string) ($data['body'] ?? '');

        if (! empty($data['folder_id'])) {
            $data['project_id'] = DocFolder::query()->whereKey($data['folder_id'])->value('project_id');
        }

        $doc = DB::transaction(function () use ($actor, $data, $tagIds) {
            $doc = new Doc($data);
            $doc->user()->associate($actor->user);
            $doc->position = $data['position'] ?? DocPositions::next($actor->user->id, $doc->project_id, $doc->folder_id);
            $doc->save();

            $this->syncTags->handle($doc, $tagIds);
            $doc->recordActivity($actor, 'created');

            return $doc;
        });

        LiveUpdates::publish($actor->user->id, Doc::TYPE, $doc->id, 'created', [$doc->project_id], $tagIds);

        return $doc;
    }
}
