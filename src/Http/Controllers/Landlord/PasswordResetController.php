<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Landlord\Core\Operators\OperatorPasswordLink;
use Apex\Landlord\Http\Controllers\Controller;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

// Password-reset flow for CENTRAL operators. The tenant Breeze controllers live
// behind PreventAccessFromCentralDomains (tenant.php) and read tenant Settings,
// so operators need their own central-domain flow. Reuses the same Auth Vue pages
// via configurable route props; resets against the central `users` table.
class PasswordResetController extends Controller
{
    public function request(): Response
    {
        return Inertia::render(config('landlord.pages.forgot_password', 'Auth/ForgotPassword'), [
            'status' => session('status'),
            'emailRoute' => 'landlord.password.email',
            'loginRoute' => 'landlord.login',
        ]);
    }

    public function email(Request $request): RedirectResponse
    {
        $request->validate(['email' => 'required|email']);

        $status = OperatorPasswordLink::send((string) $request->input('email'));

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', __($status))
            : back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render(config('landlord.pages.reset_password', 'Auth/ResetPassword'), [
            'email' => $request->email,
            'token' => $request->route('token'),
            'storeRoute' => 'landlord.password.store',
            'passwordPolicy' => ['min' => 8, 'mixedCase' => false, 'numbers' => false, 'symbols' => false],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('landlord.login')->with('status', __($status));
        }

        throw ValidationException::withMessages(['email' => [trans($status)]]);
    }
}
