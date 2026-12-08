<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Instance-wide settings, stored as a single row.
 *
 * @property bool $registration_open
 * @property Carbon|null $setup_completed_at
 */
#[Fillable(['registration_open', 'setup_completed_at'])]
class InstanceSetting extends Model
{
    /**
     * Get the settings row, creating it with defaults on first access.
     */
    public static function current(): self
    {
        return static::query()->oldest('id')->first() ?? static::query()->create(['registration_open' => false]);
    }

    /**
     * Determine whether the first-run setup is still pending.
     */
    public static function needsSetup(): bool
    {
        return ! User::query()->exists();
    }

    public function isSetupCompleted(): bool
    {
        return $this->setup_completed_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'registration_open' => 'boolean',
            'setup_completed_at' => 'datetime',
        ];
    }
}
