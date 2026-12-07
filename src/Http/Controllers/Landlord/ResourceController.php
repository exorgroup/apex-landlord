<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Landlord\Http\Controllers\Controller;
use Apex\Landlord\Http\Requests\StoreResourceRequest;
use Apex\Landlord\Http\Requests\UpdateResourceRequest;
use Apex\Landlord\Core\Models\Resource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

// Catalogue: resource definitions CRUD (central console, MULTITENANCY.md §3.0).
class ResourceController extends Controller
{
    private const SORTABLE = ['id', 'key', 'label', 'sort_order'];

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $sort = in_array($request->query('sort'), self::SORTABLE, true) ? $request->query('sort') : 'sort_order';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->query('perPage', 10);

        $resources = Resource::query()
            ->when($search !== '', fn ($q) => $q->where('key', 'like', "%{$search}%")->orWhere('label', 'like', "%{$search}%"))
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render(config('landlord.pages.resources', 'Landlord/Catalog/Resources'), [
            'resources' => $resources,
            'filters' => compact('search', 'sort', 'direction', 'perPage'),
            'rules' => StoreResourceRequest::clientRules(),
        ]);
    }

    public function store(StoreResourceRequest $request): RedirectResponse
    {
        $resource = Resource::create($request->validated());

        return back()->with('success', "Resource \"{$resource->label}\" was created.");
    }

    public function update(UpdateResourceRequest $request, Resource $resource): RedirectResponse
    {
        $resource->update($request->validated());

        return back()->with('success', "Resource \"{$resource->label}\" was updated.");
    }

    public function destroy(Resource $resource): RedirectResponse
    {
        $label = $resource->label;
        $resource->delete();

        return back()->with('success', "Resource \"{$label}\" was archived.");
    }
}
