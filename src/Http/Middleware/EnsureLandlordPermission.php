<?php

namespace Apex\Landlord\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The landlord console's gate (`landlord.gate`): route name → apex-autentica resource (longest
 * prefix in `landlord.routes`) and action (`landlord.actions` by route name, else by HTTP
 * verb), then `$user->hasPermission($resource, $action)`.
 *
 * FAILS CLOSED: a route this gate guards but cannot map is refused, never let through. (A host
 * gate that passes unmapped routes ships new screens ungated the day someone forgets the map.)
 */
class EnsureLandlordPermission
{
    private const VERB_ACTIONS = ['GET' => 'read', 'HEAD' => 'read', 'POST' => 'create', 'PUT' => 'update', 'PATCH' => 'update', 'DELETE' => 'delete'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $name = (string) $request->route()?->getName();
        $resource = self::resourceFor($name);
        $action = config("landlord.actions.{$name}") ?? (self::VERB_ACTIONS[$request->method()] ?? null);

        if (! $user || ! $resource || ! $action || ! method_exists($user, 'hasPermission') || ! $user->hasPermission($resource, $action)) {
            abort(403);
        }

        return $next($request);
    }

    /** The resource for a route name: the longest matching prefix in `landlord.routes`. */
    public static function resourceFor(string $routeName): ?string
    {
        $map = (array) config('landlord.routes', []);
        $parts = explode('.', $routeName);

        for ($i = count($parts); $i > 0; $i--) {
            $candidate = implode('.', array_slice($parts, 0, $i));
            if (isset($map[$candidate])) {
                return $map[$candidate];
            }
        }

        return null;
    }
}
