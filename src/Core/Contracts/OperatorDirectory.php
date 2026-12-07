<?php

namespace Apex\Landlord\Core\Contracts;

/**
 * Who receives the landlord's operator alerts (new enrolment, subscription changes,
 * storage pool nearly full). The default reads `landlord.operators.emails`; an
 * apex-autentica-backed directory replaces it in L2.
 */
interface OperatorDirectory
{
    /**
     * Addresses for an alert. `$alert` names it (e.g. `storage_pool`,
     * `operator_tenant_enrolled`) so a directory may route alerts differently.
     *
     * @return list<string>
     */
    public function emails(string $alert): array;
}
