<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Landlord\Http\Controllers\Controller;
use Apex\Landlord\Core\Billing\BillingReports;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Sales report (central console, MULTITENANCY.md §C5). A manual, period-based report of
// sales (paid Stripe invoices + credit notes) classified by VAT treatment — domestic MT,
// EU B2B reverse charge, EU B2C (OSS, per country) and non-EU — so the operator can fill
// in the Malta VAT return / OSS return. Defaults to last calendar month.
class SalesReportController extends Controller
{
    public function index(Request $request, BillingReports $reports): Response
    {
        [$from, $to] = $this->period($request);

        return Inertia::render(config('landlord.pages.sales_report', 'Landlord/SalesReport/Index'), [
            'report' => $reports->salesReport($from, $to),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }

    public function export(Request $request, BillingReports $reports): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $report = $reports->salesReport($from, $to);
        $filename = "sales-report_{$report['from']}_{$report['to']}.csv";

        $currency = strtoupper((string) config('landlord.currency.code', 'eur'));

        return response()->streamDownload(function () use ($report, $currency) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Type', 'Number', 'Tenant', 'Country', 'VAT No', 'Treatment', 'Box', 'Net ('.$currency.')', 'VAT ('.$currency.')']);
            foreach ($report['rows'] as $r) {
                fputcsv($out, [
                    $r['date'], $r['type'], $r['number'], $r['tenant'], $r['country'], $r['vat_no'],
                    $r['treatment'], $r['box'], number_format($r['net'], 2, '.', ''), number_format($r['tax'], 2, '.', ''),
                ]);
            }
            fputcsv($out, []);
            fputcsv($out, ['', '', '', '', '', '', '', 'Total', number_format($report['totals']['net'], 2, '.', ''), number_format($report['totals']['tax'], 2, '.', '')]);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    // Resolve the [from, to] period from the request, defaulting to last calendar month.
    private function period(Request $request): array
    {
        $from = $request->filled('from') ? Carbon::parse($request->input('from')) : Carbon::now()->subMonthNoOverflow()->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->input('to')) : Carbon::now()->subMonthNoOverflow()->endOfMonth();

        // Guard against a reversed range.
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from->startOfDay(), $to->endOfDay()];
    }
}
