<?php

namespace Apex\Landlord\Core\Jobs;

use Apex\Landlord\Core\Contracts\OperatorDirectory;
use Apex\Landlord\Core\Mail\TemplatedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Sends an operator notification (by email-template key) to the OperatorDirectory's addresses.
 * Runs SYNCHRONOUSLY (not ShouldQueue), so it sends without a queue worker. Recipients and
 * templates are resolved in CENTRAL context, so it works when dispatched from a tenant request.
 * Per-recipient guarded: one failure never stops the rest.
 */
class NotifyOperators
{
    use Dispatchable, Queueable, SerializesModels;

    public function __construct(
        public string $templateKey,
        public array $vars = [],
        public array $facts = [],
        public ?string $ctaUrl = null,
    ) {}

    public function handle(TemplatedMail $mail, OperatorDirectory $operators): void
    {
        // The WHOLE body is guarded, the recipient lookup included: inside tenancy()->central()
        // an uncaught throw would skip re-initialising the tenant and leave the `tenant`
        // connection purged for the rest of the request (a 500 at session write).
        $send = function () use ($mail, $operators) {
            try {
                foreach (array_unique($operators->emails($this->templateKey)) as $email) {
                    try {
                        $mail->send($this->templateKey, $email, $this->vars, null, [], $this->ctaUrl, $this->facts);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        };

        (function_exists('tenancy') && tenancy()->initialized)
            ? tenancy()->central($send)
            : $send();
    }
}
