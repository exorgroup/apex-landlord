<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Landlord\Http\Controllers\Controller;
use Apex\Landlord\Core\Metrics\DashboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

// Landlord console overview (MULTITENANCY.md §6). Live platform stats + historical
// trends (period switcher) + subscription mix, recent tenants and module adoption.
class DashboardController extends Controller
{
    public function index(Request $request, DashboardService $dashboard): Response
    {
        return Inertia::render(config('landlord.pages.dashboard', 'Landlord/Dashboard'), [
            'dashboard' => $dashboard->build((string) $request->query('period', '90d')),
        ]);
    }
}
