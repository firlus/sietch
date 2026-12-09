<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\UpdatePreferences;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PreferencesController extends Controller
{
    public function update(Request $request, UpdatePreferences $updatePreferences): RedirectResponse
    {
        $updatePreferences->handle($request->user(), $request->only('task_layout'));

        return back();
    }
}
