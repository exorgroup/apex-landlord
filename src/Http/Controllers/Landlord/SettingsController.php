<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Landlord\Core\Contracts\ProvidesSettings;
use Apex\Landlord\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The console's Settings page: one tab per `landlord.settings.sections` class (the package's
 * Platform tab, plus whatever the host registers). One form; each tab stores its own fields.
 */
class SettingsController extends Controller
{
    public function index(): Response
    {
        $sections = $this->sections();

        return Inertia::render(config('landlord.pages.settings', 'Landlord/Settings/Index'), [
            'sections' => array_map(fn (ProvidesSettings $s) => [
                'key' => $s->key(),
                'label' => $s->label(),
                'icon' => $s->icon(),
                'description' => $s->description(),
                'fields' => $s->fields(),
            ], $sections),
            'values' => array_merge(...array_map(fn (ProvidesSettings $s) => $s->values(), $sections) ?: [[]]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $sections = $this->sections();
        $validated = $request->validate(array_merge(...array_map(fn (ProvidesSettings $s) => $s->rules(), $sections) ?: [[]]));

        foreach ($sections as $section) {
            $section->save(array_intersect_key($validated, $section->rules()));
        }

        return back()->with('success', 'Settings saved.');
    }

    /** @return list<ProvidesSettings> */
    private function sections(): array
    {
        return array_values(array_map(fn (string $class) => app($class), (array) config('landlord.settings.sections', [])));
    }
}
