<?php

namespace App\Models\Concerns;

use App\Models\Activity;
use App\Support\Actor;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasActivity
{
    /**
     * @return MorphMany<Activity, $this>
     */
    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject')->oldest('created_at');
    }

    /**
     * Record a change made by the given actor.
     *
     * @param  array<string, array{from: mixed, to: mixed}>|null  $changes
     */
    public function recordActivity(Actor $actor, string $event, ?array $changes = null): Activity
    {
        return $this->activities()->create([
            'user_id' => $actor->user->id,
            'event' => $event,
            'changes' => $changes,
            ...$actor->attributes(),
        ]);
    }
}
