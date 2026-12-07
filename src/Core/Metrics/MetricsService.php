<?php

namespace Apex\Landlord\Core\Metrics;

use Apex\Landlord\Core\Contracts\CollectsMetrics;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\PlatformMetric;
use Apex\Landlord\Core\Models\Tenant;
use Illuminate\Support\Carbon;
use Laravel\Cashier\Subscription;

/**
 * Platform metrics for the landlord dashboard: today's live figures, the daily snapshot, the
 * historical series for the period switcher, and a backfill so the charts are not empty on
 * day one. Product-specific counts come from the host's CollectsMetrics collectors and are
 * kept in `extras`.
 */
class MetricsService
{
    /** Today's live metrics: the source of truth for the headline numbers. */
    public function computeToday(): array
    {
        $freePlanIds = Plan::where('is_free', true)->pluck('id')->all();

        return [
            'tenants' => $this->tenantModel()::count(),
            'paid_subs' => Subscription::where('stripe_status', 'active')->whereNull('ends_at')->count(),
            'free_subs' => $this->tenantModel()::query()->whereIn('data->plan_id', $freePlanIds ?: [-1])->count(),
            'mrr_cents' => $this->currentMrrCents(),
            'extras' => $this->collect(),
        ];
    }

    // Dates are compared as Carbon values, not Y-m-d strings: a DATE column (MySQL) and a
    // datetime-formatted one (SQLite) then both match.

    /** Upsert today's snapshot row. */
    public function snapshot(): PlatformMetric
    {
        return PlatformMetric::updateOrCreate(['date' => Carbon::today()], $this->computeToday());
    }

    /** Daily metric rows in [from, to], ascending; collector values are merged into each row. */
    public function series(Carbon $from, Carbon $to): array
    {
        return PlatformMetric::whereBetween('date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->orderBy('date')
            ->get()
            ->map(fn (PlatformMetric $r) => [
                'date' => $r->date->toDateString(),
                'tenants' => $r->tenants,
                'paid_subs' => $r->paid_subs,
                'free_subs' => $r->free_subs,
                'mrr' => round($r->mrr_cents / 100, 2),
            ] + ($r->extras ?? []))->all();
    }

    /** True MRR in cents: Σ active subscriptions' recurring amount, annual normalised ÷12. */
    public function currentMrrCents(): int
    {
        $mrr = 0;
        foreach (Subscription::where('stripe_status', 'active')->whereNull('ends_at')->get() as $sub) {
            $tenant = $this->tenantModel()::find($sub->tenant_id);
            if (! $tenant) {
                continue;
            }
            try {
                $ss = $tenant->stripe()->subscriptions->retrieve($sub->stripe_id, ['expand' => ['items.data.price', 'latest_invoice']]);
                $interval = $ss->items->data[0]->price->recurring->interval ?? 'month';
                // Recurring amount = latest invoice subtotal (excl. tax; includes add-ons).
                $amount = $ss->latest_invoice->subtotal ?? null;
                if ($amount === null) {
                    $amount = 0;
                    foreach ($ss->items->data as $it) {
                        $amount += ($it->price->unit_amount ?? 0) * ($it->quantity ?? 1);
                    }
                }
                $mrr += $interval === 'year' ? intdiv((int) $amount, 12) : (int) $amount;
            } catch (\Throwable) {
                // skip a subscription we cannot read
            }
        }

        return $mrr;
    }

    /**
     * Backfill daily rows for the last $days. Today's row is real; past rows are reconstructed
     * where possible (tenants from created_at, paid subscriptions from created/ended) and
     * approximated where not (MRR scaled by paid subscriptions; collector values ramped by the
     * tenant count, as there is no history). Real points replace them as the daily job runs.
     */
    public function backfill(int $days = 120): int
    {
        $today = $this->computeToday();
        $curTenants = max(1, $today['tenants']);
        $curPaid = max(1, $today['paid_subs']);
        $subs = Subscription::get(['created_at', 'ends_at', 'stripe_status']);
        $written = 0;

        for ($i = $days; $i >= 0; $i--) {
            $day = Carbon::today()->subDays($i);
            if ($i === 0) {
                PlatformMetric::updateOrCreate(['date' => $day], $today);
                $written++;

                continue;
            }

            $eod = $day->copy()->endOfDay();
            $tenants = $this->tenantModel()::where('created_at', '<=', $eod)->count();
            $paid = $subs->filter(fn ($s) => $s->created_at && $s->created_at <= $eod && (! $s->ends_at || $s->ends_at > $eod))->count();

            PlatformMetric::updateOrCreate(['date' => $day], [
                'tenants' => $tenants,
                'paid_subs' => $paid,
                'free_subs' => max(0, $tenants - $paid),
                'mrr_cents' => (int) round($today['mrr_cents'] * ($paid / $curPaid)),
                'extras' => array_map(fn ($v) => (int) round($v * ($tenants / $curTenants)), $today['extras']),
            ]);
            $written++;
        }

        return $written;
    }

    /** Every collector's values for today; a failing collector is reported and skipped. */
    private function collect(): array
    {
        $extras = [];
        foreach ((array) config('landlord.metrics.collectors', []) as $class) {
            try {
                /** @var CollectsMetrics $collector */
                $collector = app($class);
                $extras = array_merge($extras, $collector->today());
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $extras;
    }

    /** @return class-string<Tenant> */
    private function tenantModel(): string
    {
        return Tenant::model();
    }
}
