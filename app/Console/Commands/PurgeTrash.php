<?php

namespace App\Console\Commands;

use App\Actions\Trash\PurgeEntity;
use App\Support\Trash;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sietch:purge-trash')]
#[Description('Delete tasks, docs and folders that have been in the trash for more than 30 days')]
class PurgeTrash extends Command
{
    public function handle(PurgeEntity $purgeEntity): int
    {
        $cutoff = now()->subDays(Trash::DAYS);
        $purged = 0;

        foreach (Trash::TYPES as $class) {
            $class::onlyTrashed()->where('deleted_at', '<', $cutoff)->orderBy('deleted_at')->each(function ($entity) use ($purgeEntity, &$purged) {
                if ($entity->newQueryWithoutScopes()->whereKey($entity->getKey())->exists()) {
                    $purgeEntity->handle($entity);
                    $purged++;
                }
            });
        }

        $this->info("{$purged} Elemente endgültig gelöscht.");

        return self::SUCCESS;
    }
}
