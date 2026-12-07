<?php

namespace Apex\Landlord\Core\Events;

/** Grace ran out without payment: the tenant was suspended (Billing, automatic). A host pauses its service here (Pando: the players). (U15-15) */
class LicenceLapsed extends TenantEvent {}
