<?php

namespace App\Http\Controllers\Setup;

use App\Actions\Fortify\CreateNewUser;
use App\Http\Controllers\Controller;
use App\Models\InstanceSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * First-run setup, step 1: create the super admin account.
 */
class AccountController extends Controller
{
    public function create(): Response
    {
        abort_unless(InstanceSetting::needsSetup(), 404);

        return Inertia::render('setup/account');
    }

    public function store(Request $request, CreateNewUser $createNewUser): RedirectResponse
    {
        $user = DB::transaction(function () use ($request, $createNewUser) {
            abort_unless(InstanceSetting::needsSetup(), 404);

            $user = $createNewUser->create($request->only('name', 'email', 'password'));
            $user->forceFill(['is_super_admin' => true, 'email_verified_at' => now()])->save();

            InstanceSetting::current();

            return $user;
        });

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->route('setup.registration');
    }
}
