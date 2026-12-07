<?php

namespace Apex\Landlord\Http;

use Illuminate\Support\Facades\Route;

/**
 * The landlord console's menu, as data: `landlord.nav.items` (the package's sections) plus
 * `landlord.nav.extra` (the host's, e.g. Pando's Player releases), grouped by section in
 * `landlord.nav.sections` order. An item is shown only if its route exists and the operator
 * may read its resource; an empty section disappears. Shared to every console page as
 * `landlordNav` (ShareLandlordNav).
 */
class Navigation
{
    /** @return list<array{section: string, items: list<array{key: string, label: string, icon: ?string, href: string}>}> */
    public static function for($user): array
    {
        $items = array_merge((array) config('landlord.nav.items', []), (array) config('landlord.nav.extra', []));
        $sections = (array) config('landlord.nav.sections', []);

        $visible = array_filter($items, fn (array $item) => Route::has($item['route'])
            && (empty($item['resource']) || ($user && method_exists($user, 'hasPermission') && $user->hasPermission($item['resource'], 'read'))));

        $grouped = [];
        foreach ($visible as $item) {
            $grouped[$item['section'] ?? ''][] = [
                'key' => $item['key'],
                'label' => $item['label'],
                'icon' => $item['icon'] ?? null,
                'href' => route($item['route']),
            ];
        }

        // configured order first, then any section a host invented
        $order = array_values(array_unique(array_merge($sections, array_keys($grouped))));

        return array_values(array_filter(array_map(
            fn (string $section) => isset($grouped[$section]) ? ['section' => $section, 'items' => $grouped[$section]] : null,
            $order,
        )));
    }
}
