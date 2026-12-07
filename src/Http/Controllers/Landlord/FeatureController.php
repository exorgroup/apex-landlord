<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Landlord\Http\Controllers\Controller;
use Apex\Landlord\Http\Requests\StoreFeatureRequest;
use Apex\Landlord\Http\Requests\UpdateFeatureRequest;
use Apex\Landlord\Core\Models\Feature;
use Apex\Landlord\Core\Entitlements\SnapshotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

// Catalogue: feature definitions CRUD (central console, MULTITENANCY.md §3.0).
// Pattern: docs/CRUD-PATTERN.md.
class FeatureController extends Controller
{
    private const SORTABLE = ['id', 'key', 'label', 'type', 'sort_order'];

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $sort = in_array($request->query('sort'), self::SORTABLE, true) ? $request->query('sort') : 'sort_order';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->query('perPage', 10);

        $features = Feature::query()
            ->when($search !== '', fn ($q) => $q->where('key', 'like', "%{$search}%")->orWhere('label', 'like', "%{$search}%"))
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render(config('landlord.pages.features', 'Landlord/Catalog/Features'), [
            'features' => $features,
            'filters' => compact('search', 'sort', 'direction', 'perPage'),
            'types' => Feature::TYPES,
            // The form's rules, from the Form Request itself (D19).
            'rules' => StoreFeatureRequest::clientRules(),
        ]);
    }

    public function store(StoreFeatureRequest $request): RedirectResponse
    {
        $feature = Feature::create($request->validated());

        return back()->with('success', "Feature \"{$feature->label}\" was created.");
    }

    public function update(UpdateFeatureRequest $request, Feature $feature): RedirectResponse
    {
        $feature->update($request->validated());

        return back()->with('success', "Feature \"{$feature->label}\" was updated.");
    }

    public function destroy(Feature $feature): RedirectResponse
    {
        $label = $feature->label;
        $feature->delete();

        return back()->with('success', "Feature \"{$label}\" was archived.");
    }

    // The global kill switch (MULTITENANCY.md §5.0). Flip globally_enabled, then
    // re-mirror every tenant snapshot so the change takes effect platform-wide
    // (propagation A). Synchronous at the current scale; moves to a queued job
    // when tenant counts grow.
    public function toggle(Feature $feature, SnapshotService $snapshots): RedirectResponse
    {
        $feature->update(['globally_enabled' => ! $feature->globally_enabled]);
        $snapshots->syncAll();

        $state = $feature->globally_enabled ? 'enabled' : 'disabled';

        return back()->with('success', "Feature \"{$feature->label}\" {$state} for all tenants.");
    }
}
