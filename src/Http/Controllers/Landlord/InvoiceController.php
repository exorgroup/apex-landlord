<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Landlord\Http\Controllers\Controller;
use Apex\Landlord\Core\Billing\BillingReports;
use Inertia\Inertia;
use Inertia\Response;

// Invoices ledger (central console, MULTITENANCY.md §C5). Reads finalized invoices
// from Stripe across all tenants.
class InvoiceController extends Controller
{
    public function index(BillingReports $reports): Response
    {
        return Inertia::render(config('landlord.pages.invoices', 'Landlord/Invoices/Index'), [
            'invoices' => $reports->invoices(),
        ]);
    }
}
