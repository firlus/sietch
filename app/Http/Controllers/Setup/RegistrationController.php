<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateInstanceSettingsRequest;
use App\Models\InstanceSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * First-run setup, step 2: decide whether others may register.
 */
class RegistrationController extends Controller
{
    public function create(Request $request): Response
    {
        $settings = InstanceSetting::current();

        abort_unless($request->user()->isSuperAdmin() && ! $settings->isSetupCompleted(), 404);

        return Inertia::render('setup/registration', [
            'registrationOpen' => $settings->registration_open,
        ]);
    }

    public function store(UpdateInstanceSettingsRequest $request): RedirectResponse
    {
        $settings = InstanceSetting::current();

        abort_if($settings->isSetupCompleted(), 404);

        $settings->update([
            'registration_open' => $request->boolean('registration_open'),
            'setup_completed_at' => now(),
        ]);

        return redirect()->route('home');
    }
}
