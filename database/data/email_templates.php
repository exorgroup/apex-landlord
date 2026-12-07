<?php

// The default operator-editable email templates. Seeded ONLY where the key is
// missing (EmailTemplate::seedMissing), so an operator's edits are never overwritten.
// `{{ app }}` is the app's name (landlord.branding.name), supplied by TemplatedMail.

return [
    [
        'key' => 'signup_verification',
        'name' => 'Signup — email verification',
        'description' => null,
        'subject' => 'Confirm your {{ app }} workspace',
        'body' => '<p>Hi,</p>
<p>Your {{ app }} workspace <strong>{{ company }}</strong> is ready. Confirm your email address to activate your account and get started.</p>
<p style="color:#8A94A6;font-size:13px;">This link expires in 24 hours. If you didn’t request this, you can safely ignore this email.</p>',
        'variables' => [['token' => 'company', 'label' => 'Company / workspace name']],
    ],
    [
        'key' => 'tenant_suspended',
        'name' => 'Tenant — suspended',
        'description' => null,
        'subject' => 'Your {{ app }} workspace has been suspended',
        'body' => '<p>Hi {{ owner_name }},</p>
<p>Your {{ app }} workspace <strong>{{ tenant }}</strong> has been suspended.</p>
<p><strong>Reason ({{ category }}):</strong> {{ reason }}</p>
<p>Please get in touch so we can resolve this and restore your access.</p>',
        'variables' => [
            ['token' => 'owner_name', 'label' => 'Owner name'],
            ['token' => 'tenant', 'label' => 'Tenant / workspace id'],
            ['token' => 'category', 'label' => 'Suspension category'],
            ['token' => 'reason', 'label' => 'Reason note'],
        ],
    ],
    [
        'key' => 'tenant_resumed',
        'name' => 'Tenant — resumed',
        'description' => null,
        'subject' => 'Your {{ app }} workspace is active again',
        'body' => '<p>Hi {{ owner_name }},</p>
<p>Good news — your {{ app }} workspace <strong>{{ tenant }}</strong> is active again. You can sign in and pick up where you left off.</p>',
        'variables' => [
            ['token' => 'owner_name', 'label' => 'Owner name'],
            ['token' => 'tenant', 'label' => 'Tenant / workspace id'],
        ],
    ],
    [
        'key' => 'plan_changed',
        'name' => 'Plan — changed',
        'description' => null,
        'subject' => 'Changes to your {{ app }} plan',
        'body' => '<p>Hi {{ owner_name }},</p>
<p>We’re making some changes to your <strong>{{ plan }}</strong> plan, effective {{ effective }}.</p>
{{ changes }}
<p>No action is needed — these changes apply automatically. If you have any questions, just reply to this email.</p>',
        'variables' => [
            ['token' => 'owner_name', 'label' => 'Owner name'],
            ['token' => 'plan', 'label' => 'New plan name'],
            ['token' => 'effective', 'label' => 'Effective date'],
            ['token' => 'changes', 'label' => 'Rendered change list (HTML)'],
        ],
    ],
    [
        'key' => 'password_reset',
        'name' => 'Password reset',
        'description' => null,
        'subject' => 'Reset your {{ app }} password',
        'body' => '<p>Hi {{ name }},</p>
<p>We received a request to reset the password for your {{ app }} account. Use the button below to choose a new one. If you didn’t make this request, you can safely ignore this email — your password won’t change.</p>
<p style="color:#8A94A6;font-size:13px;">For your security, this link expires in 60 minutes and can only be used once.</p>',
        'variables' => [['token' => 'name', 'label' => 'Recipient first name']],
    ],
    [
        'key' => 'email_verify',
        'name' => 'Email verification',
        'description' => null,
        'subject' => 'Verify your email address',
        'body' => '<p>Hi {{ name }},</p>
<p>Please confirm this is the right email for your {{ app }} account. Verifying keeps your account secure and ensures you receive important alerts about your account.</p>',
        'variables' => [['token' => 'name', 'label' => 'Recipient first name']],
    ],
    [
        'key' => 'plan_invite',
        'name' => 'Plan invite — private access code',
        'description' => null,
        'subject' => 'You’re invited to the {{ plan }} plan on {{ app }}',
        'body' => '<p>Hi,</p>
<p>You’ve been invited to the <strong>{{ plan }}</strong> plan on {{ app }}. Use the button below to create your workspace and subscribe.</p>
<p><strong>Important:</strong> register using this email address (<strong>{{ email }}</strong>) — otherwise you’ll only see our standard plans.</p>
<p style="color:#8A94A6;font-size:13px;">This invitation is valid for 10 days.</p>',
        'variables' => [
            ['token' => 'plan', 'label' => 'Plan name'],
            ['token' => 'email', 'label' => 'Invited email'],
        ],
    ],
    [
        'key' => 'operator_tenant_enrolled',
        'name' => 'Operator — tenant enrolled',
        'description' => null,
        'subject' => 'New tenant enrolled: {{ tenant }} ({{ plan }})',
        'body' => '<p>A new tenant has enrolled on {{ app }}.</p>
<p><strong>{{ company }}</strong> — workspace <strong>{{ tenant }}</strong> — signed up to the <strong>{{ plan }}</strong> plan ({{ cycle }}), via {{ source }}.</p>',
        'variables' => [
            ['token' => 'tenant', 'label' => 'Workspace subdomain'],
            ['token' => 'company', 'label' => 'Company name'],
            ['token' => 'owner_email', 'label' => 'Owner email'],
            ['token' => 'plan', 'label' => 'Plan name'],
            ['token' => 'cycle', 'label' => 'Billing cycle'],
            ['token' => 'source', 'label' => 'self-serve | operator'],
        ],
    ],
    [
        'key' => 'operator_tenant_changed',
        'name' => 'Operator — tenant subscription changed',
        'description' => null,
        'subject' => '{{ change }}: {{ tenant }}',
        'body' => '<p>A tenant subscription has changed.</p>
<p><strong>{{ tenant }}</strong> — <strong>{{ change }}</strong>. {{ detail }}</p>
<p style="color:#8A94A6;font-size:13px;">By {{ actor }}.</p>',
        'variables' => [
            ['token' => 'tenant', 'label' => 'Workspace subdomain'],
            ['token' => 'change', 'label' => 'Change type (e.g. Plan changed / Resources added / Cancelled)'],
            ['token' => 'detail', 'label' => 'Change detail (from → to / add-on summary)'],
            ['token' => 'actor', 'label' => 'Who made the change'],
        ],
    ],
    [
        'key' => 'operator_checkout_failed',
        'name' => 'Operator — checkout failed',
        'description' => 'A customer who chose to pay did not end up on their plan (U15-14).',
        'subject' => 'Checkout failed: {{ tenant }} ({{ plan }})',
        'body' => '<p>A customer chose a paid plan on {{ app }}, but did not end up on it.</p>
<p><strong>{{ tenant }}</strong> — <strong>{{ plan }}</strong> ({{ cycle }}). Reason: <strong>{{ reason }}</strong>.</p>
<p>{{ detail }}</p>
<p>{{ action }}</p>',
        'variables' => [
            ['token' => 'tenant', 'label' => 'Workspace subdomain'],
            ['token' => 'plan', 'label' => 'Plan chosen'],
            ['token' => 'cycle', 'label' => 'Billing cycle'],
            ['token' => 'reason', 'label' => 'Failure reason code'],
            ['token' => 'detail', 'label' => 'What happened'],
            ['token' => 'action', 'label' => 'What to do'],
        ],
    ],
    [
        'key' => 'licence_payment_failed',
        'name' => 'Licence — payment failed',
        'description' => 'First failed payment: grace starts (U15-15).',
        'subject' => 'Payment failed for your {{ app }} workspace',
        'body' => '<p>Hi {{ owner_name }},</p>
<p>We couldn’t take the latest payment for <strong>{{ company }}</strong> ({{ tenant }}). Your service keeps running until <strong>{{ pause_date }}</strong>; after that it will be paused until payment is received.</p>
<p>Please update your payment details on your Billing page.</p>',
        'variables' => [
            ['token' => 'owner_name', 'label' => 'Recipient name'],
            ['token' => 'tenant', 'label' => 'Workspace subdomain'],
            ['token' => 'company', 'label' => 'Company name'],
            ['token' => 'pause_date', 'label' => 'When the service pauses'],
        ],
    ],
    [
        'key' => 'licence_grace_reminder',
        'name' => 'Licence — grace ending soon',
        'description' => 'About a day before the grace period ends (U15-15).',
        'subject' => 'Your {{ app }} service pauses on {{ pause_date }}',
        'body' => '<p>Hi {{ owner_name }},</p>
<p>We still haven’t received payment for <strong>{{ company }}</strong> ({{ tenant }}). Your service will be paused on <strong>{{ pause_date }}</strong>.</p>
<p>Update your payment details on your Billing page to keep it running.</p>',
        'variables' => [
            ['token' => 'owner_name', 'label' => 'Recipient name'],
            ['token' => 'tenant', 'label' => 'Workspace subdomain'],
            ['token' => 'company', 'label' => 'Company name'],
            ['token' => 'pause_date', 'label' => 'When the service pauses'],
        ],
    ],
    [
        'key' => 'licence_lapsed',
        'name' => 'Licence — service paused',
        'description' => 'Grace expired without payment: the tenant is suspended (U15-15).',
        'subject' => 'Your {{ app }} service has been paused',
        'body' => '<p>Hi {{ owner_name }},</p>
<p>We didn’t receive payment for <strong>{{ company }}</strong> ({{ tenant }}), so the service has been paused.</p>
<p>It resumes automatically as soon as payment is received: update your payment details on your Billing page.</p>',
        'variables' => [
            ['token' => 'owner_name', 'label' => 'Recipient name'],
            ['token' => 'tenant', 'label' => 'Workspace subdomain'],
            ['token' => 'company', 'label' => 'Company name'],
            ['token' => 'pause_date', 'label' => 'When the service pauses'],
        ],
    ],
    [
        'key' => 'licence_restored',
        'name' => 'Licence — payment received',
        'description' => 'Payment received after a failure: the service is restored (U15-15).',
        'subject' => 'Your {{ app }} service is running again',
        'body' => '<p>Hi {{ owner_name }},</p>
<p>Thank you — payment for <strong>{{ company }}</strong> ({{ tenant }}) has been received and the service is running normally.</p>',
        'variables' => [
            ['token' => 'owner_name', 'label' => 'Recipient name'],
            ['token' => 'tenant', 'label' => 'Workspace subdomain'],
            ['token' => 'company', 'label' => 'Company name'],
            ['token' => 'pause_date', 'label' => 'When the service pauses'],
        ],
    ],
];
