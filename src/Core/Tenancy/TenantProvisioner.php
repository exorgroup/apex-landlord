<?php

namespace Apex\Landlord\Core\Tenancy;

use Apex\Landlord\Core\Contracts\SeedsTenant;
use Apex\Landlord\Core\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Provisions a tenant, for both the operator's wizard and self-serve signup.
 *
 * Creating the tenant fires stancl's pipeline (CreateDatabase → MigrateDatabase →
 * SyncTenantSnapshot → the host's `landlord.provisioning.jobs`). Then the domain, then, inside
 * the new tenant database, the host's SeedsTenant::seed(), the owner, SeedsTenant::setUpOwner().
 * On any failure the tenant is deleted again (dropping its database) and the error rethrown.
 */
class TenantProvisioner
{
    /**
     * `owner_password_hash` is ALREADY hashed.
     *
     * @param  array{subdomain: string, company_name: string, plan_id: int|null, owner_name: string, owner_email: string, owner_password_hash: string, email_verified?: bool}  $data
     */
    public function provision(array $data): Tenant
    {
        $tenantModel = Tenant::model();

        $tenant = $tenantModel::create([
            'id' => $data['subdomain'],
            'company_name' => $data['company_name'],
            'plan_id' => $data['plan_id'],
            'billing_email' => $data['owner_email'], // the Stripe customer's email
        ]);

        try {
            $tenant->domains()->create(['domain' => $data['subdomain']]);

            $tenant->run(function () use ($tenant, $data) {
                $seeder = app()->bound(SeedsTenant::class) ? app(SeedsTenant::class) : null;
                $seeder?->seed($tenant);

                $owner = $this->createOwner($data);
                $seeder?->setUpOwner($tenant, $owner);
            });
        } catch (\Throwable $e) {
            try {
                $tenant->delete(); // drops the database (and its scoped user)
            } catch (\Throwable) {
                // best-effort cleanup
            }
            throw $e;
        }

        \Apex\Landlord\Core\Events\TenantProvisioned::dispatch($tenant);

        return $tenant;
    }

    /** The owner's id inside the tenant database (for impersonation auto-login). */
    public function ownerId(Tenant $tenant, string $email): int|string|null
    {
        return $tenant->run(fn () => $this->userModel()::where('email', $email)->value('id'));
    }

    private function createOwner(array $data): Model
    {
        $userModel = $this->userModel();
        $owner = $userModel::forceCreate([
            'name' => $data['owner_name'],
            'email' => $data['owner_email'],
            'password' => Str::random(40), // placeholder; the real hash is written below
        ]);

        // The password arrives ALREADY hashed (self-serve stores a hash; the operator passes
        // Hash::make of a temporary one): write it with the query builder so a `hashed` cast
        // cannot hash it twice. email_verified_at is rarely fillable, so it goes here too.
        DB::table($owner->getTable())->where($owner->getKeyName(), $owner->getKey())->update([
            'password' => $data['owner_password_hash'],
            'email_verified_at' => ($data['email_verified'] ?? false) ? now() : null,
        ]);

        return $owner->refresh();
    }

    /** @return class-string<Model> */
    private function userModel(): string
    {
        return config('auth.providers.users.model');
    }
}
