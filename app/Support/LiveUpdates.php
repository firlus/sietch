<?php

namespace App\Support;

use App\Events\EntityChanged;

/**
 * Publishes entity changes to open clients. The tab that caused a change
 * (identified by Inertia's X-Socket-ID header) is skipped: it already shows
 * the result.
 */
final class LiveUpdates
{
    /**
     * @param  array<int, string|null>  $projectIds
     * @param  array<int, string>  $tagIds
     */
    public static function publish(int $userId, string $type, string $id, string $action, array $projectIds = [], array $tagIds = []): void
    {
        broadcast(EntityChanged::for($userId, $type, $id, $action, $projectIds, $tagIds))->toOthers();
    }
}
