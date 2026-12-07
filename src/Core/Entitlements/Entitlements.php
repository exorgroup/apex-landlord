<?php

namespace Apex\Landlord\Core\Entitlements;

use Apex\Landlord\Core\Models\EntitlementSnapshot;

// Phase D2 (MULTITENANCY.md §5): the tenant app's read API over its entitlement
// snapshot. Answers "is this feature unlocked?", "what's the ceiling?", and "is there
// room for one more?" from the tenant-DB cache (written by SnapshotService from
// central). Resolve in TENANT context (an identified request or $tenant->run()).
//
// This is a CACHE, not the security boundary (§5.2): reads (hiding locked UI, drawing
// quota bars) trust it; quota-consuming writes re-check central before committing.
class Entitlements
{
    private ?EntitlementSnapshot $snapshot = null;

    private bool $loaded = false;

    // Authoritative plan data re-fetched from CENTRAL at quota-consuming write time
    // (§5.2), cached for the request. Null until first needed.
    private ?array $central = null;

    public function snapshot(): ?EntitlementSnapshot
    {
        if (! $this->loaded) {
            $this->snapshot = EntitlementSnapshot::current();
            // Auto-switch (§4.2): if a staged plan change is now effective, promote it
            // to current on read so enforcement uses the new entitlements at the boundary.
            if ($this->snapshot && $this->snapshot->pendingIsDue()) {
                $this->snapshot->promotePending();
            }
            $this->loaded = true;
        }

        return $this->snapshot;
    }

    // Drop cached state (e.g. after a re-sync within the same request).
    public function refresh(): void
    {
        $this->snapshot = null;
        $this->loaded = false;
        $this->central = null;
    }

    // Whether a feature is unlocked for this tenant (present in the snapshot = plan
    // includes it AND it is globally enabled, §5.0).
    public function has(string $feature): bool
    {
        $value = $this->features()[$feature] ?? false;

        return $value !== false && $value !== null;
    }

    // The raw value of a feature (numeric ceiling like storage_gb → 20, or true), or
    // $default when the tenant doesn't have it.
    public function value(string $feature, mixed $default = null): mixed
    {
        return $this->features()[$feature] ?? $default;
    }

    // The resolved ceiling (base + add-ons) for a resource, or null if the plan places
    // no limit on it (treated as unconstrained by allowsAnother()).
    public function limit(string $resource): ?int
    {
        $limits = $this->limits();
        if (! array_key_exists($resource, $limits)) {
            return null; // absent → uncapped (defensive; catalogue resources are always present)
        }

        // null = unlimited (uncapped); an integer (incl. 0 = not offered) is the ceiling.
        return $limits[$resource] === null ? null : (int) $limits[$resource];
    }

    // Current usage of a resource in the tenant DB, via the config map.
    public function used(string $resource): int
    {
        $model = config("landlord.resources.{$resource}");

        return $model ? (int) $model::count() : 0;
    }

    // Headroom left on a resource, or null when unconstrained.
    public function remaining(string $resource): ?int
    {
        $limit = $this->limit($resource);

        return $limit === null ? null : max(0, $limit - $this->used($resource));
    }

    // Whether the tenant may create $n more of a resource without exceeding its ceiling.
    public function allowsAnother(string $resource, int $n = 1): bool
    {
        $limit = $this->limit($resource);
        if ($limit === null) {
            return true; // resource not capped by this plan
        }

        return $this->used($resource) + $n <= $limit;
    }

    // ── Write-time enforcement (re-checks CENTRAL, §5.2) ──────────────────────────
    // The snapshot is a cache; quota-consuming writes (create display, add user,
    // upload media) must verify against the source of truth, so these methods read
    // the live plan/subscription from central rather than the cached snapshot.

    // The authoritative limit for a resource from central, or null if uncapped.
    public function authoritativeLimit(string $resource): ?int
    {
        $limits = $this->authoritative()['limits'] ?? [];
        if (! array_key_exists($resource, $limits)) {
            return null;
        }

        return $limits[$resource] === null ? null : (int) $limits[$resource];
    }

    // The authoritative value of a feature from central (e.g. storage_gb ceiling).
    public function authoritativeValue(string $feature, mixed $default = null): mixed
    {
        return ($this->authoritative()['features'] ?? [])[$feature] ?? $default;
    }

    // A user-facing message if creating $n more of a resource would exceed the
    // authoritative ceiling, or null if allowed.
    public function denyForResource(string $resource, int $n = 1): ?string
    {
        $limit = $this->authoritativeLimit($resource);
        if ($limit === null) {
            return null; // not capped by this plan
        }

        $used = $this->used($resource);
        if ($used + $n > $limit) {
            $label = ucfirst(str_replace('_', ' ', $resource)); // e.g. areas → "Areas"
            if ($limit === 0) {
                return "{$label} isn’t included in your plan. Upgrade to a plan that offers it.";
            }

            return "{$label} limit reached: your plan allows {$limit}, and {$used} are in use. "
                .'Upgrade or add capacity to create more.';
        }

        return null;
    }

    // A user-facing message if storing $incomingBytes more would exceed the storage
    // ceiling, or null if allowed (or storage is unconstrained for this plan). Storage is
    // a resource whose limit is expressed in the plan's configured unit (MB/GB/TB); usage
    // is the sum of stored bytes.
    // Bytes currently counting against the plan. update11 P3 — the model may expose a
    // `countsTowardStorage` scope (Media does) to exclude staging rows, e.g. a video whose
    // RAW upload is still being compressed; its final size is charged when it completes.
    /** Bytes the CURRENT tenant stores (run inside its context), or null when the app sells no storage. */
    public static function storageBytesUsed(): ?int
    {
        $cfg = config('landlord.storage');

        return $cfg ? (new static)->usedStorageBytes($cfg) : null;
    }

    private function usedStorageBytes(array $cfg): int
    {
        $model = $cfg['model'];
        $query = $model::query();
        if (method_exists($model, 'scopeCountsTowardStorage')) {
            $query->countsTowardStorage();
        }

        return (int) $query->sum($cfg['column']);
    }

    public function denyForStorage(int $incomingBytes): ?string
    {
        $cfg = config('landlord.storage');
        if (! $cfg) {
            return null;
        }

        $limit = $this->authoritativeLimit($cfg['resource']);
        if ($limit === null) {
            return null; // plan places no storage ceiling
        }

        $unit = $this->authoritative()['storage_unit'] ?? 'MB';
        $limitBytes = (int) round(((float) $limit) * self::unitBytes($unit));
        $used = (int) $this->usedStorageBytes($cfg);
        if ($used + $incomingBytes > $limitBytes) {
            $label = in_array(strtoupper($unit), ['KB', 'MB', 'GB', 'TB'], true) ? strtoupper($unit) : $unit;

            return "Storage limit reached ({$limit} {$label}). Delete unused media or upgrade your plan to add more.";
        }

        return null;
    }

    // The plan's configured storage display unit (MB/GB/TB), cached in the snapshot.
    public function storageUnit(): string
    {
        return $this->snapshot()?->storage_unit ?: 'MB';
    }

    // Bytes in one unit of the given storage unit. Unknown/blank → MB.
    public static function unitBytes(string $unit): int
    {
        return match (strtoupper($unit)) {
            'KB' => 1024,
            'GB' => 1024 ** 3,
            'TB' => 1024 ** 4,
            default => 1024 ** 2, // MB
        };
    }

    // The entitlements payload shared with the UI (snapshot read — cache is fine for
    // hiding locked sections and drawing quota bars; §5.2).
    public function forInertia(): array
    {
        $snap = $this->snapshot();

        return [
            'plan' => $snap?->plan_name,
            'status' => $snap?->status ?? 'none',
            'features' => $snap?->features ?? [],
            'limits' => $snap?->limits ?? [],
            'storageUnit' => $this->storageUnit(),
            'licence' => $this->licence(),
        ];
    }

    /**
     * The licence (U15-15): `state` active | grace | lapsed, and `validUntil` (ISO 8601, null =
     * no expiry). A host shows a grace banner from it and hands `validUntil` to its devices.
     *
     * @return array{state: string, validUntil: ?string}
     */
    public function licence(): array
    {
        $snap = $this->snapshot();

        return [
            'state' => $snap?->licence_state ?? 'active',
            'validUntil' => $snap?->licence_valid_until?->toIso8601String(),
        ];
    }

    public function planName(): ?string
    {
        return $this->snapshot()?->plan_name;
    }

    public function status(): string
    {
        return $this->snapshot()?->status ?? 'none';
    }

    // Live plan limits/features from central (the source of truth), cached per
    // request. Falls back to the snapshot when not in tenant context.
    private function authoritative(): array
    {
        if ($this->central === null) {
            $tenant = tenant();
            $this->central = $tenant
                ? tenancy()->central(fn () => app(SnapshotService::class)->build($tenant))
                : ['features' => $this->features(), 'limits' => $this->limits()];
        }

        return $this->central;
    }

    private function features(): array
    {
        return $this->snapshot()?->features ?? [];
    }

    private function limits(): array
    {
        return $this->snapshot()?->limits ?? [];
    }
}
