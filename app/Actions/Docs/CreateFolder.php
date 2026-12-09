<?php

namespace App\Actions\Docs;

use App\Models\DocFolder;
use App\Support\Actor;
use App\Support\LiveUpdates;
use Illuminate\Support\Facades\Validator;

class CreateFolder
{
    /**
     * Create a folder. A subfolder always takes its parent's project.
     *
     * @param  array<string, mixed>  $input
     */
    public function handle(Actor $actor, array $input): DocFolder
    {
        $data = Validator::make($input, DocRules::createFolder($actor->user))->validate();

        if (! empty($data['parent_id'])) {
            $data['project_id'] = DocFolder::query()->whereKey($data['parent_id'])->value('project_id');
        }

        $folder = new DocFolder($data);
        $folder->user()->associate($actor->user);
        $folder->position = $data['position'] ?? DocPositions::nextFolder($actor->user->id, $folder->project_id, $folder->parent_id);
        $folder->save();

        LiveUpdates::publish($actor->user->id, DocFolder::TYPE, $folder->id, 'created', [$folder->project_id]);

        return $folder;
    }
}
