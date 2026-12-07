<?php

namespace Apex\Landlord\Core\Licence;

use Apex\Landlord\Core\Contracts\BillingContacts;
use Apex\Landlord\Core\Contracts\OperatorDirectory;
use Apex\Landlord\Core\Entitlements\SnapshotService;
use Apex\Landlord\Core\Events\LicenceLapsed;
use Apex\Landlord\Core\Events\LicencePaymentFailed;
use Apex\Landlord\Core\Events\LicenceRestored;
use Apex\Landlord\Core\Mail\TemplatedMail;
use Apex\Landlord\Core\Models\PlatformSetting;
use Apex\Landlord\Core\Models\Tenant;
use Illuminate\Support\Carbon;

/**
 * The licence transitions (update13 Part A, U15-15). Central context.
 *
 * - paymentFailed(): the first failed attempt starts grace (later attempts change nothing).
 * - paid(): records the paid-through date; after a failure, clears grace and lifts an
 *   AUTOMATIC Billing suspension (an operator's own suspension stays).
 * - enforce(): hourly; grace ran out → automatic Billing suspension; ~24h before → one reminder.
 *
 * Every transition re-syncs the snapshot and emails the tenant's BillingContacts; the
 * failed / lapsed / restored ones also go to the landlord's report address for the tenant.
 */
class LicenceService
{
    public function __construct(
        private SnapshotService $snapshots,
        private TemplatedMail $mail,
        private BillingContacts $contacts,
        private OperatorDirectory $operators,
    ) {}

    public function paymentFailed(Tenant $tenant): void
    {
        if ($tenant->payment_failed_at) {
            return; // grace started at the FIRST failed attempt (A1)
        }

        $tenant->forceFill(['payment_failed_at' => now(), 'grace_reminded_at' => null])->save();
        $this->snapshots->sync($tenant);
        LicencePaymentFailed::dispatch($tenant);
        $this->notify($tenant, 'licence_payment_failed', landlordToo: true);
    }

    public function paid(Tenant $tenant, ?int $periodEnd = null): void
    {
        $wasFailing = $tenant->payment_failed_at !== null;
        $changes = $periodEnd ? ['paid_through' => Carbon::createFromTimestamp($periodEnd)] : [];

        if ($wasFailing) {
            $changes += ['payment_failed_at' => null, 'grace_reminded_at' => null];
        }
        if (LicenceState::isAutomaticSuspension($tenant)) {
            $changes += ['suspended_at' => null, 'suspended_category' => null, 'suspended_reason' => null, 'suspended_by' => null];
        }
        if (! $changes) {
            return;
        }

        $tenant->forceFill($changes)->save();
        $this->snapshots->sync($tenant);

        if ($wasFailing) {
            LicenceRestored::dispatch($tenant);
            $this->notify($tenant, 'licence_restored', landlordToo: true);
        }
    }

    /** @return array{lapsed: list<string>, reminded: list<string>} tenant keys acted on */
    public function enforce(): array
    {
        $done = ['lapsed' => [], 'reminded' => []];

        foreach (Tenant::model()::whereNotNull('payment_failed_at')->cursor() as $tenant) {
            try {
                $cycle = $this->snapshots->build($tenant)['cycle'];
                $state = LicenceState::state($tenant, $cycle);
                $endsAt = LicenceState::graceEndsAt($tenant, $cycle);

                if ($state === LicenceState::LAPSED && ! $tenant->isSuspended()) {
                    $tenant->forceFill([
                        'suspended_at' => now(),
                        'suspended_category' => 'Billing',
                        'suspended_reason' => 'Payment not received by the end of the grace period.',
                        'suspended_by' => LicenceState::SYSTEM,
                    ])->save();
                    $this->snapshots->sync($tenant);
                    LicenceLapsed::dispatch($tenant);
                    $this->notify($tenant, 'licence_lapsed', landlordToo: true, cycle: $cycle);
                    $done['lapsed'][] = (string) $tenant->getKey();
                } elseif ($state === LicenceState::GRACE && ! $tenant->grace_reminded_at && $endsAt->lte(now()->addDay())) {
                    $tenant->forceFill(['grace_reminded_at' => now()])->save();
                    $this->notify($tenant, 'licence_grace_reminder', landlordToo: false, cycle: $cycle);
                    $done['reminded'][] = (string) $tenant->getKey();
                }
            } catch (\Throwable $e) {
                report($e); // one tenant must not stop the rest
            }
        }

        return $done;
    }

    /**
     * The landlord-side address for a tenant's billing alerts: its own report email, else the
     * central default (`licence_report_email` platform setting, else config), else the
     * operators, so an alert is never dropped (A-4).
     *
     * @return list<string>
     */
    public function reportEmails(Tenant $tenant): array
    {
        $address = $tenant->billing_report_email
            ?: PlatformSetting::get('licence_report_email')
            ?: config('landlord.licence.report_email');

        return $address ? [(string) $address] : $this->operators->emails('licence');
    }

    private function notify(Tenant $tenant, string $template, bool $landlordToo, ?string $cycle = null): void
    {
        $cycle ??= $this->snapshots->build($tenant)['cycle'];
        $endsAt = LicenceState::graceEndsAt($tenant, $cycle);
        $vars = [
            'owner_name' => (string) ($tenant->company_name ?? $tenant->getKey()),
            'tenant' => (string) $tenant->getKey(),
            'company' => (string) ($tenant->company_name ?? $tenant->getKey()),
            'pause_date' => $endsAt ? $endsAt->toDayDateTimeString() : '—',
        ];
        $facts = [['Workspace', (string) $tenant->getKey()], ['Pauses', $vars['pause_date']]];

        $to = $this->contacts->for($tenant);
        if ($landlordToo) {
            $to = array_merge($to, $this->reportEmails($tenant));
        }

        foreach (array_unique(array_filter($to)) as $email) {
            $this->mail->send($template, $email, $vars, null, [], $this->billingUrl($tenant), $facts);
        }
    }

    /** The tenant's Billing page: https://{subdomain}.{primary central domain}/billing. */
    private function billingUrl(Tenant $tenant): ?string
    {
        $label = optional($tenant->domains()->first())->domain;
        $central = ((array) config('tenancy.central_domains', []))[0] ?? null;
        if (! $label || ! $central) {
            return null;
        }
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return "{$scheme}://{$label}.{$central}/billing";
    }
}
