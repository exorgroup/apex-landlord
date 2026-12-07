<?php

namespace Apex\Landlord\Core\Mail;

use Apex\Landlord\Core\Mail\TemplatedMailable;
use Apex\Landlord\Core\Models\EmailTemplate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

// Renders an operator-managed email template (by key) and sends it. Placeholder
// substitution is a safe single pass — `{{ token }}` → the provided value, HTML-escaped
// in the body, unknown tokens left untouched (no executable logic). Send failures are
// logged, not thrown, so a failed email never breaks the surrounding action.
class TemplatedMail
{
    // $vars are HTML-escaped in the body (safe for user data); $rawVars are inserted
    // verbatim (for pre-rendered HTML blocks like a change list — caller must escape).
    // $ctaUrl renders the shell's branded CTA button (label comes from the EmailStyles
    // profile); $facts renders the optional [label, value] table.
    public function send(string $key, string $toEmail, array $vars = [], ?string $toName = null, array $rawVars = [], ?string $ctaUrl = null, array $facts = []): bool
    {
        // email_templates is a CENTRAL table; this may be called from tenant context
        // (e.g. a tenant password reset), so always read it in central context.
        $lookup = fn () => EmailTemplate::where('key', $key)->first();
        $template = (function_exists('tenancy') && tenancy()->initialized)
            ? tenancy()->central($lookup)
            : $lookup();

        if (! $template) {
            Log::warning("Email template [{$key}] not found — email not sent.");

            return false;
        }

        // {{ app }} = the product name, available to every template.
        $vars += ['app' => (string) config('landlord.branding.name')];

        $subject = $this->render($template->subject, [], $vars + $rawVars); // plain-text subject
        $body = $this->render($template->body, $vars, $rawVars);

        $profile = EmailStyles::for($key);
        $cta = ($ctaUrl && ! empty($profile['ctaLabel']))
            ? ['label' => $profile['ctaLabel'], 'url' => $ctaUrl]
            : null;

        try {
            Mail::to($toEmail, $toName)->send(new TemplatedMailable($subject, $body, $profile, $facts, $cta, $subject));

            return true;
        } catch (\Throwable $e) {
            report($e); // e.g. SMTP unreachable in dev — surface in logs, don't crash the flow

            return false;
        }
    }

    // raw values win and are inserted verbatim; escaped values are HTML-escaped;
    // unknown tokens are left untouched.
    private function render(string $text, array $escaped, array $raw): string
    {
        return preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', function ($m) use ($escaped, $raw) {
            if (array_key_exists($m[1], $raw)) {
                return (string) $raw[$m[1]];
            }
            if (array_key_exists($m[1], $escaped)) {
                return htmlspecialchars((string) $escaped[$m[1]], ENT_QUOTES, 'UTF-8');
            }

            return $m[0];
        }, $text);
    }
}
