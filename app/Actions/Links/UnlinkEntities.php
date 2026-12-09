<?php

namespace App\Actions\Links;

use App\Enums\LinkKind;
use App\Models\Link;
use App\Support\Actor;
use App\Support\Entities;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UnlinkEntities
{
    /**
     * Remove a manual link. Mention links disappear with their mention only.
     */
    public function handle(Actor $actor, Link $link): void
    {
        if ($link->kind === LinkKind::Mention) {
            throw ValidationException::withMessages(['link' => 'Diese Verknüpfung entsteht durch eine Erwähnung im Text. Entferne die Erwähnung, um sie zu lösen.']);
        }

        $source = Entities::find($actor->user, $link->source_type, $link->source_id, withTrashed: true);
        $target = Entities::find($actor->user, $link->target_type, $link->target_id, withTrashed: true);

        DB::transaction(function () use ($actor, $link, $source, $target) {
            $link->delete();
            if ($source !== null && $target !== null) {
                LinkEntities::record($actor, $source, $target, 'unlinked');
                LinkEntities::record($actor, $target, $source, 'unlinked');
            }
        });

        foreach (array_filter([$source, $target]) as $entity) {
            LinkEntities::publish($actor, $entity, 'unlinked');
        }
    }
}
