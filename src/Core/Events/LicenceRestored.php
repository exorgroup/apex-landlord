<?php

namespace Apex\Landlord\Core\Events;

/** Payment was received after a failure: grace cleared and any automatic suspension lifted. (U15-15) */
class LicenceRestored extends TenantEvent {}
