<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Landlord\Http\Controllers\Controller;
use Apex\Landlord\Http\Requests\StorePlanRequest;
use Apex\Landlord\Http\Requests\UpdatePlanRequest;
use Apex\Landlord\Core\Models\Feature;
use Apex\Landlord\Core\Models\Plan;
use Apex\Landlord\Core\Models\PlanAccessCode;
use Apex\Landlord\Core\Models\Resource;
use Apex\Landlord\Core\Models\Tenant;
use Apex\Landlord\Core\Billing\PlanChange;
use Apex\Landlord\Core\Billing\PlanMigrationService;
use Apex\Landlord\Core\Billing\StripeSync;
use Apex\Landlord\Core\Mail\TemplatedMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

// Plans & Packages CRUD (central console). Entitlements (features/resources) come
// from the catalogue and are stored as normalized pivots (MULTITENANCY.md §3.0).
class PlanController extends Controller
{
    private const SORTABLE = ['id', 'name', 'base_price_monthly', 'sort_order'];
    private const SCALAR = ['name', 'slug', 'description', 'is_free', 'is_published', 'is_popular', 'is_custom', 'base_price_monthly', 'base_price_annual', 'sort_order'];

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $sort = in_array($request->query('sort'), self::SORTABLE, true) ? $request->query('sort') : 'sort_order';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->query('perPage', 10);

        $plans = Plan::query()
            ->with(['features', 'resources'])
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%"))
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();

        $plans->getCollection()->transform(fn (Plan $p) => $this->planRow($p));

        return Inertia::render(config('landlord.pages.plans', 'Landlord/Plans/Index'), [
            'plans' => $plans,
            'filters' => compact('search', 'sort', 'direction', 'perPage'),
            'featureDefs' => Feature::orderBy('sort_order')->get(['id', 'key', 'label', 'type', 'unit', 'section']),
            'resourceDefs' => Resource::orderBy('sort_order')->get(['id', 'key', 'label', 'unit', 'section']),
            'rules' => StorePlanRequest::clientRules(),
        ]);
    }

    public function store(StorePlanRequest $request, StripeSync $sync): RedirectResponse
    {
        $data = $request->validated();
        $plan = Plan::create(Arr::only($data, self::SCALAR));
        $this->syncEntitlements($plan, $data['features'] ?? [], $data['resources'] ?? []);

        return back()->with('success', "Plan \"{$plan->name}\" was created.".$this->pushToStripe($sync, $plan));
    }

    public function update(UpdatePlanRequest $request, Plan $plan, StripeSync $sync, PlanChange $diff): RedirectResponse
    {
        $before = $diff->capture($plan); // snapshot BEFORE the edit (for the migration diff)

        $data = $request->validated();
        $plan->update(Arr::only($data, self::SCALAR));
        $this->syncEntitlements($plan, $data['features'] ?? [], $data['resources'] ?? []);
        $warning = $this->pushToStripe($sync, $plan);

        $changes = $diff->diff($before, $plan->fresh(['features', 'resources']));

        return back()
            ->with('success', "Plan \"{$plan->name}\" was updated.".$warning)
            ->with('migration', $this->offerMigration($plan, $before, $changes));
    }

    // Migrate existing subscribers to the new pricing/entitlements (MULTITENANCY.md §4.2)
    // after the operator confirms the offer. Uses the diff cached at edit time.
    public function migrate(Plan $plan, PlanMigrationService $migrator): RedirectResponse
    {
        $cached = Cache::pull("plan_migration_{$plan->id}");
        if (! $cached) {
            return back()->with('error', 'This plan change has expired — edit the plan again to migrate subscribers.');
        }

        $r = $migrator->migrate($plan->load(['features', 'resources']), $cached['before'], $cached['changes']);

        return back()->with('success', "Migrated {$r['migrated']} subscription(s) and emailed {$r['emailed']} owner(s)".($r['failed'] ? ", {$r['failed']} failed" : '').'.');
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        $name = $plan->name;
        $plan->delete();

        return back()->with('success', "Plan \"{$name}\" was archived.");
    }

    // ── Access codes (update03) — private, single-use, email-bound invites to a custom plan ──

    public function accessCodes(Plan $plan): JsonResponse
    {
        return response()->json([
            'codes' => $plan->accessCodes()->latest('id')->get()->map(fn (PlanAccessCode $c) => $this->codeRow($c)),
        ]);
    }

    public function storeAccessCode(Request $request, Plan $plan): JsonResponse
    {
        abort_unless($plan->is_custom, 422, 'Access codes are only for custom plans.');
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        $code = PlanAccessCode::mint($plan, $data['email']);
        $this->sendInvite($code->setRelation('plan', $plan));

        return response()->json(['code' => $this->codeRow($code)]);
    }

    public function resendAccessCode(PlanAccessCode $code): JsonResponse
    {
        abort_unless($code->isRedeemable(), 422, 'This code can no longer be resent.');

        // Rotate on resend: mint a FRESH code (new value + new 10-day expiry) for the
        // same plan+email and retire the old one, so only the latest link ever works.
        $plan = $code->plan;
        $fresh = PlanAccessCode::mint($plan, $code->email);
        $code->update(['revoked_at' => now()]);
        $this->sendInvite($fresh->setRelation('plan', $plan));

        return response()->json(['code' => $this->codeRow($fresh)]);
    }

    public function revokeAccessCode(PlanAccessCode $code): JsonResponse
    {
        if (! $code->used_at && ! $code->revoked_at) {
            $code->update(['revoked_at' => now()]);
        }

        return response()->json(['code' => $this->codeRow($code->fresh())]);
    }

    // Email the customer their signup link (forgot-password-style templated mailable).
    private function sendInvite(PlanAccessCode $code): void
    {
        app(TemplatedMail::class)->send(
            'plan_invite',
            $code->email,
            ['plan' => $code->plan->name, 'email' => $code->email],
            null, [],
            route('signup.code', ['code' => $code->code]),
            [['Plan', $code->plan->name], ['Valid until', $code->expires_at->format('j M Y')]],
        );
    }

    private function codeRow(PlanAccessCode $c): array
    {
        return [
            'id' => $c->id,
            'code' => $c->code,
            'email' => $c->email,
            'status' => $c->status(),
            'url' => route('signup.code', ['code' => $c->code]),
            'expires_at' => $c->expires_at?->toDateString(),
            'used_at' => $c->used_at?->toDateString(),
            'created_at' => $c->created_at?->toDateString(),
        ];
    }

    // Push the plan catalogue to Stripe (VAT is Stripe Tax: no tax rates to push).
    public function syncStripe(StripeSync $sync): RedirectResponse
    {
        try {
            $p = $sync->syncPlans();
        } catch (\Throwable $e) {
            return back()->with('error', 'Stripe sync failed: '.$e->getMessage());
        }

        return back()->with('success', "Synced {$p} plans to Stripe.");
    }

    // ── helpers ──────────────────────────────────────────────────

    // If the edit changed subscriber-facing things and tenants are on the plan, cache
    // the diff and return an offer for the UI to confirm; else null (no migration).
    private function offerMigration(Plan $plan, array $before, array $changes): ?array
    {
        if (empty($changes) || $plan->is_custom) {
            return null;
        }
        $affected = Tenant::model()::where('data->plan_id', $plan->id)->count(); // plan_id lives in stancl `data` JSON
        if ($affected === 0) {
            return null;
        }

        Cache::put("plan_migration_{$plan->id}", ['before' => $before, 'changes' => $changes], now()->addHour());

        return ['plan_id' => $plan->id, 'plan' => $plan->name, 'changes' => $changes, 'affected' => $affected];
    }

    // Keep Stripe in lockstep with the catalogue on every create/edit (the plan is
    // already saved locally, so a Stripe outage warns rather than losing the change).
    // syncPlan upserts the Product (name) and recreates Prices when they change; only the
    // unpublished "Contact-sales" placeholder is skipped — a PUBLISHED custom plan (a coded
    // Enterprise deal, update03) syncs so its Stripe prices exist before a customer pays.
    // Reload pivots first so add-on prices reflect the just-saved resources.
    private function pushToStripe(StripeSync $sync, Plan $plan): string
    {
        try {
            $sync->syncPlan($plan->load('resources'));

            return '';
        } catch (\Throwable $e) {
            report($e);

            return ' (Saved — but Stripe sync failed; use “Sync to Stripe” to retry.)';
        }
    }

    private function planRow(Plan $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'description' => $p->description,
            'is_free' => $p->is_free,
            'is_published' => $p->is_published,
            'is_popular' => $p->is_popular,
            'is_custom' => $p->is_custom,
            'tenants' => Tenant::model()::where('data->plan_id', $p->id)->count(), // tenants on this plan

            'base_price_monthly' => $p->base_price_monthly,
            'base_price_annual' => $p->base_price_annual,
            'sort_order' => $p->sort_order,
            'features' => $p->features->mapWithKeys(fn (Feature $f) => [$f->key => $this->featureValue($f)]),
            'resources' => $p->resources->mapWithKeys(fn (Resource $r) => [$r->key => [
                'tiers' => json_decode($r->pivot->tiers ?? '[]', true) ?: [],
            ]]),
        ];
    }

    private function featureValue(Feature $f): bool|int|float|null
    {
        $v = $f->pivot->value;

        return $f->type === 'number'
            ? (is_numeric($v) ? $v + 0 : null)
            : ($v === '1' || $v === 1 || $v === true);
    }

    private function syncEntitlements(Plan $plan, array $features, array $resources): void
    {
        $featureIds = Feature::pluck('id', 'key');
        $fsync = [];
        foreach ($features as $key => $value) {
            if (! isset($featureIds[$key]) || $value === null || (is_bool($value) && ! $value)) {
                continue; // unknown, unset, or boolean-off → no row
            }
            $fsync[$featureIds[$key]] = ['value' => is_bool($value) ? '1' : (string) $value];
        }
        $plan->features()->sync($fsync);

        $resourceIds = Resource::pluck('id', 'key');
        $rsync = [];
        foreach ($resources as $key => $cfg) {
            if (! isset($resourceIds[$key])) {
                continue;
            }
            // No tiers = the plan does NOT offer this resource → don't attach it (sync
            // detaches it), so it's hidden from card/checkout and denied by enforcement.
            $tiers = $cfg['tiers'] ?? [];
            if (empty($tiers)) {
                continue;
            }
            // stripe_price_id intentionally omitted — sync preserves it on existing
            // rows (set in Phase C); new rows default to null.
            $rsync[$resourceIds[$key]] = [
                'tiers' => json_encode($tiers),
            ];
        }
        $plan->resources()->sync($rsync);
    }
}
