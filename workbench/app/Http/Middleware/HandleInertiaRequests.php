<?php

namespace Workbench\App\Http\Middleware;

use Apex\Autentica\Core\Support\PermissionMap;
use Illuminate\Http\Request;
use Inertia\Middleware;

/** What every host shares: the signed-in user, apex-autentica's permission map, flash. */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'workbench::app';

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            // auth.can + auth.canCustom: what useCan() (apex-autentica) reads.
            'auth' => [
                'user' => $request->user()?->only(['id', 'name', 'email']),
            ] + PermissionMap::for($request->user()),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ]);
    }
}
