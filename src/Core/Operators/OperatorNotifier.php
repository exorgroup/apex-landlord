<?php

namespace Apex\Landlord\Core\Operators;

use Apex\Landlord\Core\Jobs\NotifyOperators;
use Apex\Landlord\Core\Models\Tenant;

// Notifies the operators (OperatorDirectory) of tenant enrollment / subscription changes.
// Fire-and-forget: dispatches NotifyOperators AFTER the HTTP response (dispatchAfterResponse)
// and never throws to the caller, so a notification hiccup can't break — or even touch — the
// request. Critically, when called from a TENANT request (e.g. self-serve resource add-ons)
// the notifier resolves central operators inside tenancy()->central(); running that after the
// response means the session write has already happened, so the tenancy switch can't purge the
// `tenant` connection out from under it (which would 500 the whole request at teardown).
class OperatorNotifier
{
    // A new tenant was provisioned. $source = 'self-serve' | 'operator'.
    public function enrolled(Tenant $tenant, string $source, ?string $plan = null, ?string $cycle = null, ?string $ownerEmail = null): void
    {
        try {
            $company = $tenant->company_name ?? $tenant->getKey();
            $owner = $ownerEmail ?? $tenant->billing_email ?? '—';
            $vars = [
                'tenant' => $tenant->getKey(),
                'company' => $company,
                'owner_email' => $owner,
                'plan' => $plan ?? '—',
                'cycle' => $cycle ?? '—',
                'source' => $source,
            ];
            $facts = [
                ['Workspace', $tenant->getKey()],
                ['Company', $company],
                ['Owner', $owner],
                ['Plan', $plan ?? '—'],
                ['Cycle', $cycle ?? '—'],
                ['Source', $source],
            ];
            NotifyOperators::dispatchAfterResponse('operator_tenant_enrolled', $vars, $facts, $this->tenantUrl($tenant));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // A tenant's subscription changed. $change = short label; $detail = from→to / add-on summary.
    public function changed(Tenant $tenant, string $change, string $detail = '', ?string $actor = null): void
    {
        try {
            // Every subscription change comes through here exactly once: tell the host too.
            \Apex\Landlord\Core\Events\SubscriptionChanged::dispatch($tenant, $change, $detail, $actor);
            $actor = $actor ?: 'system';
            $vars = [
                'tenant' => $tenant->getKey(),
                'change' => $change,
                'detail' => $detail,
                'actor' => $actor,
            ];
            $facts = [
                ['Workspace', $tenant->getKey()],
                ['Change', $change],
                ['Detail', $detail !== '' ? $detail : '—'],
                ['By', $actor],
            ];
            NotifyOperators::dispatchAfterResponse('operator_tenant_changed', $vars, $facts, $this->tenantUrl($tenant));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function tenantUrl(Tenant $tenant): ?string
    {
        try {
            // The package's own landlord screen (slice 5); a host without it gets no link.
            return route('landlord.tenants.show', $tenant->getKey());
        } catch (\Throwable $e) {
            return null;
        }
    }
}
