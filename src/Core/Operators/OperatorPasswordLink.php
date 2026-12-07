<?php

namespace Apex\Landlord\Core\Operators;

use Apex\Landlord\Core\Mail\TemplatedMail;
use Illuminate\Support\Facades\Password;

/**
 * An operator's set-password / reset email: the branded, operator-editable `password_reset`
 * template, linking to the console's own reset page (`landlord.password.reset`).
 *
 * Not the user model's sendPasswordResetNotification(): Laravel's default links to
 * `password.reset`, which a landlord app need not have (it crashed), and a host's override
 * serves its own users (in a tenant app, a tenant page). The broker's token and throttle
 * are still Laravel's.
 */
class OperatorPasswordLink
{
    /** Send it for an operator's email; returns the broker status (Password::RESET_LINK_SENT, …). */
    public static function send(string $email): string
    {
        return Password::sendResetLink(['email' => $email], function ($user, string $token) {
            $url = route('landlord.password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]);

            app(TemplatedMail::class)->send('password_reset', $user->email, ['name' => $user->name], $user->name, [], $url);
        });
    }
}
