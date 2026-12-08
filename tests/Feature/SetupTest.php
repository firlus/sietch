<?php

namespace Tests\Feature;

use App\Models\InstanceSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_fresh_instance_redirects_every_page_to_setup(): void
    {
        $this->get('/')->assertRedirect('/setup');
        $this->get('/login')->assertRedirect('/setup');
        $this->get('/tasks/today')->assertRedirect('/setup');
    }

    public function test_the_first_account_becomes_super_admin_without_email_verification(): void
    {
        $this->post('/setup', ['name' => 'Alex Berg', 'email' => 'alex@example.org', 'password' => 'secret-password'])
            ->assertRedirect('/setup/registration');

        $user = User::query()->sole();
        $this->assertTrue($user->is_super_admin);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
    }

    public function test_setup_is_closed_once_an_account_exists(): void
    {
        User::factory()->superAdmin()->create();

        $this->get('/setup')->assertNotFound();
        $this->post('/setup', ['name' => 'Eve', 'email' => 'eve@example.org', 'password' => 'secret-password']);

        $this->assertSame(1, User::query()->count());
    }

    public function test_the_super_admin_answers_the_registration_question_before_using_the_app(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->actingAs($admin)->get('/')->assertRedirect('/setup/registration');
        $this->actingAs($admin)->get('/setup/registration')
            ->assertInertia(fn (Assert $page) => $page->component('setup/registration')->where('registrationOpen', false));

        $this->actingAs($admin)->post('/setup/registration', ['registration_open' => false])->assertRedirect('/');

        $settings = InstanceSetting::current();
        $this->assertFalse($settings->registration_open);
        $this->assertTrue($settings->isSetupCompleted());
        $this->actingAs($admin)->get('/')->assertOk();
    }

    public function test_registration_is_closed_by_default(): void
    {
        $this->completeSetup(registrationOpen: false);

        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'Eve', 'email' => 'eve@example.org', 'password' => 'secret-password'])->assertNotFound();
        $this->assertSame(1, User::query()->count());
    }

    public function test_others_can_register_when_the_admin_opens_registration(): void
    {
        $this->completeSetup(registrationOpen: true);

        $this->get('/register')->assertOk();
        $this->post('/register', ['name' => 'Kim', 'email' => 'kim@example.org', 'password' => 'secret-password'])->assertRedirect('/');

        $kim = User::query()->where('email', 'kim@example.org')->sole();
        $this->assertFalse($kim->is_super_admin);
        $this->assertAuthenticatedAs($kim);
    }

    public function test_only_the_super_admin_can_change_instance_settings(): void
    {
        $this->completeSetup(registrationOpen: false);
        $member = User::factory()->create();

        $this->actingAs($member)->get('/settings/instance')->assertForbidden();
        $this->actingAs($member)->put('/settings/instance', ['registration_open' => true])->assertForbidden();

        $admin = User::query()->where('is_super_admin', true)->sole();
        $this->actingAs($admin)->put('/settings/instance', ['registration_open' => true])->assertRedirect();
        $this->assertTrue(InstanceSetting::current()->registration_open);
    }

    public function test_users_can_log_in(): void
    {
        $this->completeSetup(registrationOpen: false);
        $user = User::factory()->create(['email' => 'kim@example.org']);

        $this->post('/login', ['email' => 'kim@example.org', 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    private function completeSetup(bool $registrationOpen): User
    {
        $admin = User::factory()->superAdmin()->create();
        InstanceSetting::current()->update(['registration_open' => $registrationOpen, 'setup_completed_at' => now()]);

        return $admin;
    }
}
