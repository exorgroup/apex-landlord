<?php

namespace Apex\Landlord\Core\Entitlements;

use Apex\Landlord\Core\Billing\GraduatedPricing;
use Apex\Landlord\Core\Contracts\OperatorDirectory;
use Apex\Landlord\Core\Mail\TemplatedMailable;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\PlatformSetting;
use Apex\Landlord\Core\Models\Tenant;
use Illuminate\Support\Facades\Mail;

// update01.md §4.6 — the platform storage-pool guard. Storage is real disk, so unlike
// displays/users we must not oversell it. Committed = Σ every tenant's RESERVED (purchased)
// storage MB (reservation model — free-included counts). Selling more storage (self-serve
// signup or operator) is refused when committed + delta would exceed the manually-set pool,
// and the operators (OperatorDirectory) are emailed once when committed crosses 85%.
//
// Runs in CENTRAL context (Tenant/plan reads + SnapshotService::build).
class StoragePool
{
    public function __construct(private SnapshotService $snapshots, private OperatorDirectory $operators) {}

    /** The catalogue resource key that holds storage (MB). */
    private function key(): string
    {
        return (string) config('landlord.storage.resource', 'storage');
    }

    public function poolMb(): int
    {
        return (int) PlatformSetting::get('storage_pool_mb', 0);
    }

    // Storage MB reserved for a tenant = its resolved storage ceiling (max(included, purchased)).
    public function reservedForTenant(Tenant $tenant): int
    {
        try {
            return (int) (($this->snapshots->build($tenant)['limits'] ?? [])[$this->key()] ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    // Total reserved across all tenants, optionally excluding one (the tenant being changed).
    public function committedMb(?string $excludeTenantKey = null): int
    {
        $sum = 0;
        foreach (Tenant::model()::cursor() as $t) {
            if ($excludeTenantKey !== null && (string) $t->getKey() === (string) $excludeTenantKey) {
                continue;
            }
            $sum += $this->reservedForTenant($t);
        }

        return $sum;
    }

    // Storage MB a plan + chosen quantities would reserve (floor = the plan's free-included band).
    public function requestedReserved(Plan $plan, array $addons): int
    {
        $r = $plan->resources->firstWhere('key', $this->key());
        $tiers = $r ? (json_decode($r->pivot->tiers ?? '[]', true) ?: []) : [];
        $included = GraduatedPricing::included($tiers) ?? 0;

        return max($included, (int) ($addons[$this->key()] ?? 0));
    }

    // Null if the request fits the pool, else a user-facing refusal message. A pool of 0
    // (unset) means "unlimited" — the guard is disabled until the landlord sets a pool.
    public function denyForSale(int $requestedMb, ?string $excludeTenantKey = null): ?string
    {
        $pool = $this->poolMb();
        if ($pool <= 0) {
            return null;
        }
        if ($this->committedMb($excludeTenantKey) + $requestedMb > $pool) {
            return 'Storage capacity reached — the platform storage pool is full. Please contact support to add capacity.';
        }

        return null;
    }

    // After a sale, email the operators ONCE when committed crosses 85% of the pool
    // (reset when it drops back under). No-op when the pool is unset.
    public function checkAndAlert(): void
    {
        $pool = $this->poolMb();
        if ($pool <= 0) {
            return;
        }
        $pct = (int) floor($this->committedMb() / $pool * 100);
        $alerted = PlatformSetting::get('storage_alert_85') === '1';

        if ($pct >= 85 && ! $alerted) {
            $this->emailOperators($this->committedMb(), $pool, $pct);
            PlatformSetting::set('storage_alert_85', '1');
        } elseif ($pct < 85 && $alerted) {
            PlatformSetting::set('storage_alert_85', '0');
        }
    }

    private function emailOperators(int $committed, int $pool, int $pct): void
    {
        try {
            $emails = $this->operators->emails('storage_pool');
            if (! $emails) {
                return;
            }
            $body = '<p><strong>Storage pool at '.$pct.'%.</strong></p>'
                .'<p>Committed '.number_format($committed).' MB of '.number_format($pool).' MB. '
                .'Add disk and raise the pool — at 100% new storage sales (including free signups) are refused.</p>';
            Mail::to($emails)->send(new TemplatedMailable(config('landlord.branding.name').' — storage pool at '.$pct.'%', $body));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
