<?php

namespace Tests;

use App\Models\InstanceSetting;
use App\Models\User;
use App\Support\Actor;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * A user on an instance whose setup is complete.
     */
    protected function workspaceUser(): User
    {
        if (! User::query()->where('is_super_admin', true)->exists()) {
            User::factory()->superAdmin()->create();
        }
        InstanceSetting::current()->update(['setup_completed_at' => now()]);

        return User::factory()->create();
    }

    protected function actorFor(User $user): Actor
    {
        return Actor::user($user);
    }
}
