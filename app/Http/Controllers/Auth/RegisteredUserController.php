<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Fortify\CreateNewUser;
use App\Http\Controllers\Controller;
use App\Models\InstanceSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Self-registration for further users. Only available while the super admin
 * has opened registration for this instance.
 */
class RegisteredUserController extends Controller
{
    public function create(): Response
    {
        abort_unless(InstanceSetting::current()->registration_open, 404);

        return Inertia::render('auth/register');
    }

    public function store(Request $request, CreateNewUser $createNewUser): RedirectResponse
    {
        abort_unless(InstanceSetting::current()->registration_open, 404);

        $user = $createNewUser->create($request->only('name', 'email', 'password'));

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->route('home');
    }
}
