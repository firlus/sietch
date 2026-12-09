<?php

namespace App\Actions\Docs;

use App\Models\Doc;
use App\Support\Actor;

class DuplicateDoc
{
    public function __construct(private CreateDoc $createDoc) {}

    /**
     * Copy a doc with its body and labels into the same folder.
     */
    public function handle(Actor $actor, Doc $doc): Doc
    {
        return $this->createDoc->handle($actor, [
            'title' => mb_substr($doc->title.' (Kopie)', 0, 500),
            'body' => $doc->body,
            'project_id' => $doc->project_id,
            'folder_id' => $doc->folder_id,
            'position' => $doc->position + 0.5,
            'tag_ids' => $doc->tags()->pluck('tags.id')->all(),
        ]);
    }
}
