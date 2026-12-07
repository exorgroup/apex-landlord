<?php

namespace Apex\Landlord\Core\Billing;

use Apex\Landlord\Core\Models\Tenant;
use Apex\Locale\Exceptions\VatRateMissing;
use Apex\Locale\Models\Country;
use Apex\Locale\Vat\VatResolver;
use Illuminate\Support\Carbon;

// Billing reporting from Stripe (MULTITENANCY.md §C5): the invoices ledger, the VAT
// report (per-rate net/tax for recon), and dashboard revenue. Fetches each
// tenant's finalized invoices once per request and caches them. (At scale this moves
// to a webhook-populated local cache; live reads are fine for the current volume.)
class BillingReports
{
    private ?array $cache = null;

    // EU member states (apex-locale `Country::euMembers()`), read once per report — used to
    // split domestic / EU / non-EU sales for the VAT return. (Northern Ireland VAT is out of
    // scope for a SaaS supply.)
    private ?array $eu = null;

    private function isEu(string $country): bool
    {
        return in_array($country, $this->eu ??= Country::euMembers(), true);
    }

    /** Raw finalized invoices across all tenants (newest first). */
    public function invoices(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $rows = [];
        foreach (Tenant::model()::whereNotNull('stripe_id')->get() as $tenant) {
            try {
                foreach ($tenant->invoicesIncludingPending() as $invoice) {
                    $si = $invoice->asStripeInvoice();
                    if ($si->status === 'draft') {
                        continue; // not a real invoice yet
                    }
                    $taxes = $si->total_taxes ?? [];

                    $rows[] = [
                        'id' => $si->id,
                        'number' => $si->number,
                        'tenant' => $tenant->company_name ?? $tenant->getKey(),
                        'tenant_id' => $tenant->getKey(),
                        'subtotal' => $si->subtotal / 100,
                        'tax' => array_sum(array_map(fn ($t) => $t->amount, $taxes)) / 100,
                        'total' => $si->total / 100,
                        'status' => $si->status,
                        'date' => Carbon::createFromTimestamp($si->created)->toDateString(),
                        'created' => $si->created,
                        'pdf' => $si->invoice_pdf,
                        'url' => $si->hosted_invoice_url,
                        'taxes' => array_map(fn ($t) => [
                            'rate_id' => $t->tax_rate_details->tax_rate ?? null,
                            'amount' => $t->amount / 100,
                            'net' => ($t->taxable_amount ?? 0) / 100,
                        ], $taxes),
                    ];
                }
            } catch (\Throwable $e) {
                // skip a tenant whose Stripe data is unreachable
            }
        }

        usort($rows, fn ($a, $b) => $b['created'] <=> $a['created']);

        return $this->cache = $rows;
    }

    /**
     * Sales report for a period (MULTITENANCY.md §C5). Paid invoices + credit notes
     * between $from and $to, classified by VAT treatment so the operator can transcribe
     * the figures onto the home country's VAT return (landlord.vat) (and the OSS return for EU B2C). Invoices are
     * paid immediately via Stripe, so there are no open invoices — only `paid` count.
     */
    public function salesReport(Carbon $from, Carbon $to): array
    {
        $groups = [];   // domestic / eu_reverse / outside_scope / unknown
        $oss = [];      // EU B2C, keyed by destination country
        $rows = [];     // per-document detail

        $window = ['gte' => $from->timestamp, 'lte' => $to->timestamp];

        $add = function (array $cl, ?string $country, float $net, float $tax) use (&$groups, &$oss) {
            if ($cl['key'] === 'oss') {
                $oss[$country] ??= ['country' => $country, 'net' => 0, 'tax' => 0, 'count' => 0];
                $oss[$country]['net'] += $net;
                $oss[$country]['tax'] += $tax;
                $oss[$country]['count']++;

                return;
            }
            $groups[$cl['key']] ??= ['key' => $cl['key'], 'label' => $cl['label'], 'box' => $cl['box'], 'net' => 0, 'tax' => 0, 'count' => 0];
            $groups[$cl['key']]['net'] += $net;
            $groups[$cl['key']]['tax'] += $tax;
            $groups[$cl['key']]['count']++;
        };

        foreach (Tenant::model()::whereNotNull('stripe_id')->get() as $tenant) {
            $name = $tenant->company_name ?? $tenant->getKey();
            try {
                $client = $tenant->stripe();

                // Sales — paid invoices in the period.
                foreach ($client->invoices->all(['customer' => $tenant->stripe_id, 'status' => 'paid', 'created' => $window, 'limit' => 100])->autoPagingIterator() as $si) {
                    $country = $si->customer_address->country ?? null;
                    $hasVat = ! empty($si->customer_tax_ids);
                    $taxes = $si->total_taxes ?? $si->total_tax_amounts ?? [];
                    $reason = $taxes[0]->taxability_reason ?? null;
                    $net = $si->subtotal / 100;                                  // tax-exclusive base
                    $tax = array_sum(array_map(fn ($t) => $t->amount, $taxes)) / 100;
                    $cl = $this->classifySale($country, $reason, $hasVat, $tax);

                    $add($cl, $country, $net, $tax);
                    $rows[] = $this->saleRow('Invoice', $si->number, $si->created, $name, $country, $hasVat ? ($si->customer_tax_ids[0]->value ?? '') : '', $cl, $net, $tax);
                }

                // Refunds — credit notes in the period (negated). Country comes off the
                // linked customer.
                foreach ($client->creditNotes->all(['customer' => $tenant->stripe_id, 'created' => $window, 'limit' => 100, 'expand' => ['data.customer']])->autoPagingIterator() as $cn) {
                    $country = $cn->customer->address->country ?? null;
                    $taxes = $cn->total_taxes ?? $cn->tax_amounts ?? [];
                    $reason = $taxes[0]->taxability_reason ?? null;
                    $net = -($cn->subtotal / 100);
                    $tax = -(array_sum(array_map(fn ($t) => $t->amount, $taxes)) / 100);
                    $cl = $this->classifySale($country, $reason, false, $tax);

                    $add($cl, $country, $net, $tax);
                    $rows[] = $this->saleRow('Credit note', $cn->number, $cn->created, $name, $country, '', $cl, $net, $tax);
                }
            } catch (\Throwable $e) {
                // skip a tenant whose Stripe data is unreachable
            }
        }

        // Stable display order for the summary groups.
        $order = ['domestic' => 0, 'eu_reverse' => 1, 'outside_scope' => 2, 'unknown' => 3];
        uasort($groups, fn ($a, $b) => ($order[$a['key']] ?? 9) <=> ($order[$b['key']] ?? 9));
        ksort($oss);
        usort($rows, fn ($a, $b) => [$a['date'], $a['number']] <=> [$b['date'], $b['number']]);

        $allNet = array_sum(array_column($groups, 'net')) + array_sum(array_column($oss, 'net'));
        $allTax = array_sum(array_column($groups, 'tax')) + array_sum(array_column($oss, 'tax'));

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'groups' => array_values($groups),
            'oss' => array_values($oss),
            'rows' => $rows,
            'totals' => ['net' => $allNet, 'tax' => $allTax, 'count' => count($rows)],
        ];
    }

    // Map a sale to a VAT-return treatment from the customer country + Stripe Tax reason.
    // The seller's home country and its return's box numbers come from `landlord.vat`
    // (Malta by default); the country's name and standard rate from apex-locale.
    private function classifySale(?string $country, ?string $reason, bool $hasVat, float $tax): array
    {
        $boxes = (array) config('landlord.vat.return_boxes', []);

        if ($country === $this->homeCountry()) {
            return ['key' => 'domestic', 'label' => $this->domesticLabel(), 'box' => $boxes['domestic'] ?? '—'];
        }
        if ($country && $this->isEu($country)) {
            // B2B reverse charge: Stripe says so, or a VAT number was given and no tax taken.
            if ($reason === 'reverse_charge' || ($hasVat && abs($tax) < 0.005)) {
                return ['key' => 'eu_reverse', 'label' => 'EU B2B reverse charge (customer liable)', 'box' => $boxes['eu_reverse'] ?? '—'];
            }

            return ['key' => 'oss', 'label' => 'EU B2C (OSS)', 'box' => $boxes['oss'] ?? '—'];
        }
        if ($country) {
            return ['key' => 'outside_scope', 'label' => 'Non-EU (outside scope)', 'box' => $boxes['outside_scope'] ?? '—'];
        }

        return ['key' => 'unknown', 'label' => 'Unclassified', 'box' => '—'];
    }

    private function homeCountry(): string
    {
        return strtoupper((string) config('landlord.vat.home_country', 'MT'));
    }

    /** "Malta domestic @18%": name and today's standard rate from apex-locale; no rate on record → no "@". */
    private function domesticLabel(): string
    {
        $home = $this->homeCountry();
        $name = Country::where('iso2', $home)->value('name') ?? $home;

        try {
            $rate = app(VatResolver::class)->rate($home, 'standard');

            return $name.' domestic @'.rtrim(rtrim(number_format($rate->basisPoints / 100, 2, '.', ''), '0'), '.').'%';
        } catch (VatRateMissing) {
            return $name.' domestic';
        }
    }

    private function saleRow(string $type, ?string $number, int $created, string $tenant, ?string $country, string $vatNo, array $cl, float $net, float $tax): array
    {
        return [
            'date' => Carbon::createFromTimestamp($created)->toDateString(),
            'type' => $type,
            'number' => $number,
            'tenant' => $tenant,
            'country' => $country ?? '—',
            'vat_no' => $vatNo,
            'treatment' => $cl['key'] === 'oss' ? "EU B2C (OSS) · {$country}" : $cl['label'],
            'box' => $cl['box'],
            'net' => $net,
            'tax' => $tax,
        ];
    }

    /** Total collected (paid invoices) in the current calendar month. */
    public function revenueThisMonth(): float
    {
        $start = Carbon::now()->startOfMonth()->timestamp;
        $total = 0;
        foreach ($this->invoices() as $inv) {
            if ($inv['status'] === 'paid' && $inv['created'] >= $start) {
                $total += $inv['total'];
            }
        }

        return $total;
    }
}
