<?php

namespace Apex\Landlord\Http;

/**
 * User-facing texts of the landlord's tenant screens (flash messages), overridable per host.
 *
 * `t(key, default, replace)` returns the default with `:placeholders` filled, unless
 * `landlord.strings.resolver` names a class with the same `t()` signature, e.g. Pando's
 * per-tenant string overrides (UiStrings).
 */
class Strings
{
    public static function t(string $key, string $default, array $replace = []): string
    {
        if ($resolver = config('landlord.strings.resolver')) {
            return (string) app($resolver)->t($key, $default, $replace);
        }

        foreach ($replace as $name => $value) {
            $default = str_replace(':'.$name, (string) $value, $default);
        }

        return $default;
    }
}
