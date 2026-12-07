<?php

namespace Apex\Landlord\Core\Operators;

use Apex\Landlord\Core\Contracts\OperatorDirectory;

/** Operator alert recipients from config: `landlord.operators.emails` (every alert). */
class ConfiguredOperators implements OperatorDirectory
{
    public function emails(string $alert): array
    {
        return array_values(array_filter((array) config('landlord.operators.emails', [])));
    }
}
