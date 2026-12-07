<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Landlord\Http\Controllers\Controller;
use Apex\Landlord\Core\Models\Plan;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Cashier\Subscription;

// Subscriptions book (central console, MULTITENANCY.md §6). Read-only list across
// all tenants; row → tenant detail to manage. Backed by Cashier's local tables.
class SubscriptionController extends Controller
{
    private const SORTABLE = ['id', 'tenant_id', 'stripe_status', 'created_at'];

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $sort = in_array($request->query('sort'), self::SORTABLE, true) ? $request->query('sort') : 'created_at';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->query('perPage', 10);

        $subs = Subscription::query()
            ->with(['owner', 'items'])
            ->when($search !== '', fn ($q) => $q->where('tenant_id', 'like', "%{$search}%"))
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();

        $base = $this->basePriceIndex();

        $subs->getCollection()->transform(function (Subscription $s) use ($base) {
            $plan = '—';
            $cycle = '—';
            foreach ($s->items as $item) {
                if (isset($base[$item->stripe_price])) {
                    $plan = $base[$item->stripe_price]['plan'];
                    $cycle = $base[$item->stripe_price]['cycle'];
                }
            }

            return [
                'id' => $s->id,
                'tenant_id' => $s->tenant_id,
                'tenant' => $s->owner?->company_name ?? $s->tenant_id,
                'plan' => $plan,
                'cycle' => $cycle,
                'status' => $s->stripe_status,
                'items' => $s->items->count(),
            ];
        });

        return Inertia::render(config('landlord.pages.subscriptions', 'Landlord/Subscriptions/Index'), [
            'subscriptions' => $subs,
            'filters' => compact('search', 'sort', 'direction', 'perPage'),
        ]);
    }

    // Stripe base price id → {plan, cycle}.
    private function basePriceIndex(): array
    {
        $idx = [];
        foreach (Plan::all() as $p) {
            if ($p->stripe_price_monthly_id) {
                $idx[$p->stripe_price_monthly_id] = ['plan' => $p->name, 'cycle' => 'monthly'];
            }
            if ($p->stripe_price_annual_id) {
                $idx[$p->stripe_price_annual_id] = ['plan' => $p->name, 'cycle' => 'annual'];
            }
        }

        return $idx;
    }
}
