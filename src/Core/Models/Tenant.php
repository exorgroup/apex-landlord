<?php

declare(strict_types=1);

namespace Apex\Landlord\Core\Models;

use Laravel\Cashier\Billable;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * A tenant: one customer, isolated in its own database, identified by subdomain. It is
 * also the Stripe BILLABLE (Cashier), billed centrally and keyed by its string id.
 *
 * A host may extend this class and point `tenancy.tenant_model` and
 * `Cashier::useCustomerModel()` at its subclass. Pando keeps `App\Models\Tenant` as
 * such a subclass so the class names stored in its data do not change.
 *
 * The `tenants` table is stancl's and is not prefixed.
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use Billable {
        createAsStripeCustomer as protected cashierCreateAsStripeCustomer;
    }
    use HasDatabase;
    use HasDomains;

    /**
     * Cashier's customer columns and the suspension fields are real columns on
     * `tenants` (the webhook resolves a customer by stripe_id; the directory filters on
     * status). Everything else lives in stancl's `data` JSON.
     */
    protected function casts(): array
    {
        return [
            'payment_failed_at' => 'datetime',
            'grace_reminded_at' => 'datetime',
            'paid_through' => 'datetime',
        ];
    }

    public static function getCustomColumns(): array
    {
        return [
            'id',
            'stripe_id',
            'pm_type',
            'pm_last_four',
            'trial_ends_at',
            'suspended_at',
            'suspended_category',
            'suspended_reason',
            'suspended_by',
            // Licence enforcement (U15-15).
            'payment_failed_at',
            'grace_reminded_at',
            'paid_through',
            'billing_report_email',
        ];
    }

    /**
     * The tenant class in use: `tenancy.tenant_model` (a host subclass such as Pando's
     * App\Models\Tenant), else this one. Package code queries through it, `Tenant::model()::find()`,
     * so a host's overrides apply.
     *
     * @return class-string<self>
     */
    public static function model(): string
    {
        $class = config('tenancy.tenant_model');

        return is_string($class) && is_a($class, self::class, true) ? $class : self::class;
    }

    public function isSuspended(): bool
    {
        return ! is_null($this->suspended_at);
    }

    /**
     * Tag every customer this app creates so that, on a Stripe account shared by
     * several products, each app only ever touches its own objects.
     */
    public function createAsStripeCustomer(array $options = [], array $requestOptions = [])
    {
        $options['metadata'] = array_merge($options['metadata'] ?? [], [
            'apex_product' => (string) config('landlord.stripe.product_tag'),
            'tenant_id' => $this->getKey(),
        ]);

        return $this->cashierCreateAsStripeCustomer($options, $requestOptions);
    }

    /** Human label on the Stripe customer (company name from the tenant record). */
    public function stripeName(): ?string
    {
        return $this->company_name ?? $this->getKey();
    }

    /** Billing email on the Stripe customer; set at provisioning, stored in tenant data. */
    public function stripeEmail(): ?string
    {
        return $this->billing_email;
    }

    /**
     * VAT is computed by Stripe Tax (Cashier::calculateTaxes()): by customer location,
     * with EU B2B reverse charge. Returning [] stops Cashier attaching manual tax rates,
     * which Stripe forbids alongside automatic tax.
     */
    public function priceTaxRates(): array
    {
        return [];
    }
}
