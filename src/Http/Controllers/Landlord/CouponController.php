<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Landlord\Http\Controllers\Controller;
use Apex\Landlord\Http\Requests\StoreCouponRequest;
use Apex\Landlord\Http\Requests\UpdateCouponRequest;
use Apex\Landlord\Core\Models\Coupon;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Billing\StripeSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

// Coupons CRUD (central console, MULTITENANCY.md §4.1). Create/edit keep Stripe in
// lockstep (immutable changes recreate the Stripe Coupon/Promotion Code); toggle
// activates/deactivates the promo code; archive deactivates + soft-deletes. The grid
// shows live redemption usage, expiry and plan restriction.
class CouponController extends Controller
{
    private const SORTABLE = ['id', 'code', 'name', 'created_at'];

    public function index(Request $request, StripeSync $sync): Response
    {
        $search = trim((string) $request->query('search', ''));
        $sort = in_array($request->query('sort'), self::SORTABLE, true) ? $request->query('sort') : 'created_at';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->query('perPage', 10);

        $coupons = Coupon::query()
            ->when($search !== '', fn ($q) => $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();

        $coupons->getCollection()->transform(function (Coupon $c) use ($sync) {
            // Live redemption usage from Stripe, cached briefly.
            $usage = Cache::remember("coupon_usage_{$c->id}", 60, fn () => $sync->couponUsage($c));

            return [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
                'discount_type' => $c->discount_type,
                'percent_off' => $c->percent_off,
                'amount_off' => $c->amount_off,
                'currency' => $c->currency,
                'duration' => $c->duration,
                'duration_in_months' => $c->duration_in_months,
                'max_redemptions' => $c->max_redemptions,
                'is_active' => $c->is_active,
                'expires_at' => optional($c->expires_at)->toDateString(),
                'plan_ids' => array_map('intval', (array) ($c->plan_ids ?? [])),
                'used' => $usage['times_redeemed'],
            ];
        });

        return Inertia::render(config('landlord.pages.coupons', 'Landlord/Coupons/Index'), [
            'coupons' => $coupons,
            'filters' => compact('search', 'sort', 'direction', 'perPage'),
            'plans' => Plan::where('is_published', true)->where('is_custom', false)->orderBy('sort_order')->get(['id', 'name']),
            'rules' => StoreCouponRequest::clientRules(),
            'currency' => ['code' => config('landlord.currency.code'), 'symbol' => config('landlord.currency.symbol')],
        ]);
    }

    public function store(StoreCouponRequest $request, StripeSync $sync): RedirectResponse
    {
        $coupon = Coupon::create($request->validated());

        try {
            $sync->syncCoupon($coupon);
        } catch (\Throwable $e) {
            $coupon->forceDelete();

            return back()->with('error', 'Coupon creation failed: '.$e->getMessage());
        }

        return back()->with('success', "Coupon \"{$coupon->code}\" created.");
    }

    public function update(UpdateCouponRequest $request, Coupon $coupon, StripeSync $sync): RedirectResponse
    {
        $coupon->update($request->validated());

        try {
            $sync->syncCoupon($coupon); // recreates the Stripe coupon if immutable inputs changed
            Cache::forget("coupon_usage_{$coupon->id}");
        } catch (\Throwable $e) {
            return back()->with('error', 'Saved locally, but Stripe sync failed: '.$e->getMessage());
        }

        return back()->with('success', "Coupon \"{$coupon->code}\" updated & synced to Stripe.");
    }

    // Enable/disable without archiving (toggles the Stripe promotion code).
    public function toggle(Coupon $coupon, StripeSync $sync): RedirectResponse
    {
        $coupon->update(['is_active' => ! $coupon->is_active]);

        try {
            $sync->setCouponActive($coupon, $coupon->is_active);
        } catch (\Throwable $e) {
            report($e);
        }

        return back()->with('success', "Coupon \"{$coupon->code}\" ".($coupon->is_active ? 'activated' : 'deactivated').'.');
    }

    public function destroy(Coupon $coupon, StripeSync $sync): RedirectResponse
    {
        try {
            $sync->setCouponActive($coupon, false);
        } catch (\Throwable $e) {
            // best-effort deactivation in Stripe
        }

        $coupon->update(['is_active' => false]);
        $coupon->delete();

        return back()->with('success', "Coupon \"{$coupon->code}\" archived & deactivated.");
    }
}
