<?php

use Apex\Landlord\Http\Requests;

/**
 * U15-20: the browser's rules never drift from the server's (D19, CLAUDE.md §6.5).
 *
 * Every Form Request a screen validates against sends `clientRules()` to the page. Each of those
 * rules must also be one of the server's rules for the same field (the server is the source of
 * truth; the browser only repeats what it can check on its own). Unique, exists and closure
 * rules stay server-only: they reach the screen through Precognition or the submit's errors.
 *
 * A few browser rules say the same thing differently, and are listed with the reason.
 */
$requests = [
    Requests\StoreFeatureRequest::class,
    Requests\StoreResourceRequest::class,
    Requests\StoreCouponRequest::class,
    Requests\StorePlanRequest::class,
    Requests\StoreTenantRequest::class,
    Requests\SuspendTenantRequest::class,
    Requests\SubscribeTenantRequest::class,
    Requests\StoreUserRequest::class,
    Requests\UpdateEmailTemplateRequest::class,
    Requests\SaveLegalDocumentRequest::class,
    Requests\StoreSignupRequest::class,
    Requests\UpdateBillingDetailsRequest::class,
];

/** Browser rules that are the server's in another form: [request][field][rule] => why. */
$equivalent = [
    Requests\StoreSignupRequest::class => [
        'password' => ['string' => 'Password::defaults() is a string rule', 'min:8' => 'Password::defaults() requires 8 or more'],
        'password_confirmation' => ['required' => 'the server says `confirmed` on password', 'same:password' => 'the server says `confirmed` on password'],
    ],
    // The coupon form works in the FORM's units: the code in any case and the amount in the
    // currency; the server upper-cases the code and converts euros to cents before validating.
    // It shows only the field that applies, so "required" there is the server's required_if.
    Requests\StoreCouponRequest::class => [
        'code' => ['regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/' => 'any case in the form; upper-cased before the server checks'],
        'discount_type' => ['in:percent,amount' => 'Rule::in() on the server'],
        'percent_off' => ['required' => 'shown only for a percentage: required_if'],
        'amount_off' => ['required' => 'shown only for a fixed amount: required_if', 'numeric' => 'euros in the form; integer cents on the server', 'min:0.01' => '0.01 € = the server\'s min:1 cent'],
        'duration' => ['in:once,repeating,forever' => 'Rule::in() on the server'],
        'duration_in_months' => ['required' => 'shown only when repeating: required_if'],
    ],
];

/** The server's rules for a field as plain strings ('max:255'); objects and closures are server-only. */
function serverRuleNames(array $rules, string $field): array
{
    $list = $rules[$field] ?? [];
    $list = is_string($list) ? explode('|', $list) : $list;

    return array_values(array_filter(array_map(fn ($r) => is_string($r) ? $r : null, $list)));
}

beforeEach(fn () => $this->artisan('migrate')->run());

test('every client rule is also a server rule for that field', function () use ($requests, $equivalent) {
    $drift = [];

    foreach ($requests as $class) {
        // A request on a route carrying the parameters some rules read (the legal document's key).
        $request = $class::create('/x/terms', 'POST')->setContainer(app());
        $route = (new \Illuminate\Routing\Route('POST', '/x/{key}', []))->bind($request);
        $request->setRouteResolver(fn () => $route);
        $server = $request->rules();

        foreach ($class::clientRules() as $field => $client) {
            if (! array_key_exists($field, $server) && ! isset($equivalent[$class][$field])) {
                $drift[] = "{$class}: `{$field}` is checked in the browser but not by the server";

                continue;
            }
            $names = serverRuleNames($server, $field);
            foreach (explode('|', $client) as $rule) {
                if (! in_array($rule, $names, true) && ! isset($equivalent[$class][$field][$rule])) {
                    $drift[] = "{$class}: `{$field}` has `{$rule}` in the browser but not on the server (".implode('|', $names).')';
                }
            }
        }
    }

    expect($drift)->toBe([]);
});

test('every form request a screen uses sends its rules to the page', function () use ($requests) {
    foreach ($requests as $class) {
        expect(method_exists($class, 'clientRules'))->toBeTrue("{$class} has no clientRules()");
    }
});
