<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateInstanceSettingsRequest;
use App\Models\InstanceSetting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InstanceController extends Controller
{
    public function edit(Request $request): Response
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        return Inertia::render('settings/instance', [
            'registrationOpen' => InstanceSetting::current()->registration_open,
            'userCount' => User::query()->count(),
        ]);
    }

    public function update(UpdateInstanceSettingsRequest $request): RedirectResponse
    {
        InstanceSetting::current()->update([
            'registration_open' => $request->boolean('registration_open'),
        ]);

        return back();
    }
}
