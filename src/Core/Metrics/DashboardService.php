<?php

namespace Apex\Landlord\Core\Metrics;

use Apex\Landlord\Core\Entitlements\StoragePool;
use Apex\Landlord\Core\Models\EntitlementSnapshot;
use Apex\Landlord\Core\Models\Feature;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\Tenant;
use Illuminate\Support\Carbon;

// Assembles the landlord dashboard payload: live headline stats + historical series (from
// MetricsService) for the period switcher, the subscription mix, recent tenants and feature
// adoption. All live data. Product-specific parts come from config (`landlord.dashboard`):
// extra stat cards over the metric collectors' values, the headline usage resource shown per
// tenant, and feature icons.
class DashboardService
{
    private const PERIODS = ['7d' => 7, '30d' => 30, '90d' => 90];

    public function __construct(private MetricsService $metrics, private StoragePool $pool) {}

    public function build(string $period): array
    {
        $period = isset(self::PERIODS[$period]) ? $period : '90d';
        $days = self::PERIODS[$period];

        $from = Carbon::today()->subDays($days);
        $today = $this->metrics->computeToday();
        // Refresh today's point with live values — the stored row is only rewritten by
        // the daily job, so without this the trend/sparklines lag same-day changes.
        $series = $this->withLiveToday($this->metrics->series($from, Carbon::today()), $today);
        $first = $series[0] ?? null;

        return [
            'period' => $period,
            'stats' => $this->stats($today, $first, $series),
            'trend' => [
                'labels' => array_column($series, 'date'),
                'revenue' => array_column($series, 'mrr'),
                'paid' => array_column($series, 'paid_subs'),
            ],
            'mix' => $this->mix(),
            'recent' => $this->recentTenants(),
            'features' => $this->features(),
            'storage' => $this->storage(),
            'usage_label' => ($r = config('landlord.dashboard.usage_resource'))
                ? (\Apex\Landlord\Core\Models\Resource::where('key', $r)->value('label') ?? ucfirst($r))
                : null,
        ];
    }

    // Overlay today's live metrics onto the series (series uses euro `mrr`; computeToday
    // returns `mrr_cents`). Replaces today's stored point, or appends it.
    private function withLiveToday(array $series, array $today): array
    {
        $live = [
            'tenants' => $today['tenants'],
            'paid_subs' => $today['paid_subs'],
            'free_subs' => $today['free_subs'],
            'mrr' => round($today['mrr_cents'] / 100, 2),
        ] + ($today['extras'] ?? []);
        $date = Carbon::today()->toDateString();
        $last = array_key_last($series);
        if ($last !== null && $series[$last]['date'] === $date) {
            $series[$last] = array_merge($series[$last], $live);
        } else {
            $series[] = array_merge(['date' => $date], $live);
        }

        return $series;
    }

    private function stats(array $today, ?array $first, array $series): array
    {
        $today = $today + ($today['extras'] ?? []);
        $delta = fn (string $k) => ($today[$k] ?? 0) - ($first[$k] ?? $today[$k] ?? 0);
        $spark = fn (string $k) => array_column($series, $k) ?: [$today[$k] ?? 0];
        $mrrEur = $today['mrr_cents'] / 100;
        $mrrFirst = ($first['mrr'] ?? $mrrEur);
        $mrrDeltaPct = $mrrFirst > 0 ? round(($mrrEur - $mrrFirst) / $mrrFirst * 100) : 0;

        $sign = fn (int $n) => ($n >= 0 ? '+' : '').$n;

        // Host stat cards over collector values, e.g. ['key' => 'active_displays', 'label' => 'Active displays', 'icon' => 'tv'].
        // `icon` is an ApexIcon (Material Symbols) name; colours are the screen's, from the theme.
        $extra = array_map(fn (array $c) => [
            'key' => $c['key'], 'label' => $c['label'], 'value' => (string) ($today[$c['key']] ?? 0), 'icon' => $c['icon'] ?? 'monitoring',
            'delta' => $sign($delta($c['key'])), 'dir' => $delta($c['key']) >= 0 ? 'up' : 'down',
            'meta' => 'this period', 'spark' => $spark($c['key']),
        ], (array) config('landlord.dashboard.stats', []));

        return [
            ['key' => 'tenants', 'label' => 'Tenants', 'value' => (string) $today['tenants'], 'icon' => 'apartment',
                'delta' => $sign($delta('tenants')), 'dir' => $delta('tenants') >= 0 ? 'up' : 'down', 'meta' => 'this period',
                'spark' => $spark('tenants')],
            ...$extra,
            ['key' => 'subs', 'label' => 'Paid subscriptions', 'value' => (string) $today['paid_subs'], 'icon' => 'autorenew',
                'delta' => $sign($delta('paid_subs')), 'dir' => $delta('paid_subs') >= 0 ? 'up' : 'down', 'meta' => 'this period',
                'spark' => $spark('paid_subs')],
            ['key' => 'mrr', 'label' => 'Monthly revenue', 'value' => config('landlord.currency.symbol').number_format($mrrEur, 0), 'icon' => 'payments',
                'delta' => ($mrrDeltaPct >= 0 ? '+' : '').$mrrDeltaPct.'%', 'dir' => $mrrDeltaPct >= 0 ? 'up' : 'down', 'meta' => 'vs period start',
                'spark' => array_column($series, 'mrr') ?: [$mrrEur]],
        ];
    }

    // Per-plan tenant counts (incl. free) + free/paid split + conversion.
    private function mix(): array
    {
        $plans = Plan::where('is_published', true)->orderBy('sort_order')->get();
        $segments = $plans->map(fn (Plan $p) => [
            'name' => $p->name,
            'count' => Tenant::model()::where('data->plan_id', $p->id)->count(),
            'paid' => ! $p->is_free,
        ])->values()->all();

        $free = array_sum(array_map(fn ($s) => $s['paid'] ? 0 : $s['count'], $segments));
        $paid = array_sum(array_map(fn ($s) => $s['paid'] ? $s['count'] : 0, $segments));
        $total = $free + $paid;

        return [
            'segments' => $segments,
            'free' => $free,
            'paid' => $paid,
            'total' => $total,
            'conversion' => $total ? (int) round($paid / $total * 100) : 0,
        ];
    }

    // Newest tenants with plan badge, display usage and status.
    private function recentTenants(): array
    {
        $planById = Plan::all()->keyBy('id');

        return Tenant::model()::with('domains')->latest()->take(6)->get()->map(function (Tenant $t) use ($planById) {
            $plan = $planById->get($t->plan_id);
            $info = $this->tenantUsage($t);

            return [
                'id' => $t->id,
                'name' => $t->company_name ?: $t->id,
                'sub' => optional($t->domains->first())->domain ?? $t->id,
                'plan' => $plan?->name ?? '—',
                'paid' => $plan ? ! $plan->is_free : false,
                'usage' => $info['usage'],
                'cap' => $info['cap'],
                'status' => $t->suspended_at ? 'Suspended' : 'Active',
                'created' => optional($t->created_at)->toDateString(),
            ];
        })->all();
    }

    /**
     * The headline resource (`landlord.dashboard.usage_resource`, e.g. Pando's displays) used
     * vs its cap, read in the tenant database; null when no resource is configured.
     */
    private function tenantUsage(Tenant $t): array
    {
        $resource = config('landlord.dashboard.usage_resource');
        $model = $resource ? config("landlord.resources.{$resource}") : null;
        if (! $model) {
            return ['usage' => null, 'cap' => null];
        }

        try {
            return $t->run(fn () => [
                'usage' => $model::count(),
                'cap' => (int) (optional(EntitlementSnapshot::current())->limits[$resource] ?? 0),
            ]);
        } catch (\Throwable) {
            return ['usage' => null, 'cap' => null];   // unreachable: shown as —
        }
    }


    // Feature adoption: every catalogue feature with the number of tenants whose plan
    // includes it, regardless of which plan. Counts tenants on each plan that grants the
    // feature (plan_feature pivot).
    private function features(): array
    {
        $tenantsPerPlan = Tenant::model()::all()->groupBy(fn (Tenant $t) => $t->plan_id)->map->count();
        $plans = Plan::with('features:id')->get();

        $totals = [];   // feature_id => tenants
        $planCount = []; // feature_id => # plans granting it
        foreach ($plans as $plan) {
            $tenants = (int) ($tenantsPerPlan[$plan->id] ?? 0);
            foreach ($plan->features as $f) {
                $totals[$f->id] = ($totals[$f->id] ?? 0) + $tenants;
                $planCount[$f->id] = ($planCount[$f->id] ?? 0) + 1;
            }
        }

        return Feature::orderBy('section')->orderBy('sort_order')->orderBy('label')->get()
            ->values()
            ->map(function (Feature $f) use ($totals, $planCount) {
                $plans = $planCount[$f->id] ?? 0;

                return [
                    'name' => $f->label,
                    'meta' => $plans ? "in {$plans} plan".($plans === 1 ? '' : 's') : 'not in any plan',
                    'val' => $totals[$f->id] ?? 0,
                    'icon' => ((array) config('landlord.dashboard.feature_icons', []))[$f->key] ?? 'bolt',
                ];
            })->all();
    }

    // Platform storage-pool gauge (update01.md §4.10): sold vs pool MB. Null when the
    // pool is unset (gauge hidden).
    private function storage(): ?array
    {
        $pool = $this->pool->poolMb();
        if ($pool <= 0) {
            return null;
        }
        $committed = $this->pool->committedMb();

        return [
            'pool' => $pool,
            'committed' => $committed,
            'pct' => (int) min(100, floor($committed / $pool * 100)),
        ];
    }
}
