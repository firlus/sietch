<?php

namespace Tests;

use App\Mail\Client\MailClientFactory;
use App\Mail\Client\SmtpSender;
use App\Models\InstanceSetting;
use App\Models\User;
use App\Support\Actor;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Fakes\FakeMailClientFactory;
use Tests\Fakes\FakeSmtpSender;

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

    /**
     * Swap IMAP and SMTP for in-memory fakes.
     *
     * @return array{0: FakeMailClientFactory, 1: FakeSmtpSender}
     */
    protected function fakeMail(): array
    {
        $clients = new FakeMailClientFactory;
        $smtp = new FakeSmtpSender;
        $this->app->instance(MailClientFactory::class, $clients);
        $this->app->instance(SmtpSender::class, $smtp);

        return [$clients, $smtp];
    }

    protected function actorFor(User $user): Actor
    {
        return Actor::user($user);
    }
}
