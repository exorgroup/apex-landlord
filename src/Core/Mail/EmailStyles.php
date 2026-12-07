<?php

namespace Apex\Landlord\Core\Mail;

// The per-email "skin" for the branded email shell (resources/views/emails/shell.blade.php),
// ported from the design in rizorsi/template/pando-email.js. Operators edit the copy
// (subject + body) in email_templates; this code owns the chrome — accent colour, badge,
// medallion icon, heading and CTA label — keyed by template key. Inline-able literal
// colours only (email clients don't read CSS variables).
class EmailStyles
{
    public const BLUE = '#0B5FFF';

    public const BLUE_DARK = '#073C9F';

    public const BLUE_SOFT = '#E7EFFF';

    public const GREEN = '#137C4A';

    public const GREEN_SOFT = '#E7F4EC';

    public const ORANGE = '#C24A06';

    public const ORANGE_SOFT = '#FBEDE3';

    // Static palette shared by every email (the card chrome).
    public const INK = '#1A2233';

    public const BODY = '#4A5568';

    public const MUT = '#8A94A6';

    public const LINE = '#E6E9EF';

    public const BG = '#EEF1F6';

    public const CARD = '#FFFFFF';

    public const SOFT = '#F4F7FC';

    public const FONT = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";

    // key => chrome. Unknown keys fall back to default().
    private static function profiles(): array
    {
        return [
            'signup_verification' => ['accent' => self::BLUE, 'accentSoft' => self::BLUE_SOFT, 'badge' => 'Welcome aboard', 'icon' => 'sparkle', 'heading' => 'Welcome to '.self::app(), 'ctaLabel' => 'Confirm your email'],
            'plan_invite' => ['accent' => self::BLUE, 'accentSoft' => self::BLUE_SOFT, 'badge' => 'Invitation', 'icon' => 'sparkle', 'heading' => 'You’re invited to '.self::app(), 'ctaLabel' => 'Register now'],
            'password_reset' => ['accent' => self::BLUE, 'accentSoft' => self::BLUE_SOFT, 'badge' => 'Security', 'icon' => 'lock', 'heading' => 'Reset your password', 'ctaLabel' => 'Reset password'],
            'email_verify' => ['accent' => self::BLUE, 'accentSoft' => self::BLUE_SOFT, 'badge' => 'Verify', 'icon' => 'mail', 'heading' => 'Verify your email address', 'ctaLabel' => 'Verify email address'],
            'tenant_suspended' => ['accent' => self::ORANGE, 'accentSoft' => self::ORANGE_SOFT, 'badge' => 'Account', 'icon' => 'alert', 'heading' => 'Your workspace has been suspended', 'ctaLabel' => 'Contact support'],
            'tenant_resumed' => ['accent' => self::GREEN, 'accentSoft' => self::GREEN_SOFT, 'badge' => 'Account', 'icon' => 'sparkle', 'heading' => 'Your workspace is active again', 'ctaLabel' => 'Sign in'],
            'plan_changed' => ['accent' => self::BLUE, 'accentSoft' => self::BLUE_SOFT, 'badge' => 'Billing', 'icon' => 'sparkle', 'heading' => 'Changes to your plan', 'ctaLabel' => null],
            // update07 — internal operator notifications (Super Admins).
            'operator_tenant_enrolled' => ['accent' => self::BLUE, 'accentSoft' => self::BLUE_SOFT, 'badge' => 'Platform', 'icon' => 'users', 'heading' => 'New tenant enrolled', 'ctaLabel' => 'Open tenant'],
            'operator_checkout_failed' => ['accent' => self::ORANGE, 'accentSoft' => self::ORANGE_SOFT, 'badge' => 'Platform', 'icon' => 'alert', 'heading' => 'Checkout failed', 'ctaLabel' => 'Open tenant'],
            'operator_tenant_changed' => ['accent' => self::BLUE, 'accentSoft' => self::BLUE_SOFT, 'badge' => 'Platform', 'icon' => 'sparkle', 'heading' => 'Tenant subscription changed', 'ctaLabel' => 'Open tenant'],
        ];
    }

    /** The product name the emails carry (landlord.branding.name). */
    private static function app(): string
    {
        return (string) config('landlord.branding.name');
    }

    public static function default(): array
    {
        return ['accent' => self::BLUE, 'accentSoft' => self::BLUE_SOFT, 'badge' => 'Notice', 'icon' => 'mail', 'heading' => self::app(), 'ctaLabel' => null];
    }

    /** The chrome profile for a template key (falls back to a neutral blue default). */
    public static function for(string $key): array
    {
        return self::profiles()[$key] ?? self::default();
    }

    // 24px medallion icons (white on the accent square). Ported from pando-email.js.
    private const ICON_PATHS = [
        'sparkle' => 'M12 3v4M12 17v4M3 12h4M17 12h4M5.6 5.6l2.8 2.8M15.6 15.6l2.8 2.8M5.6 18.4l2.8-2.8M15.6 8.4l2.8-2.8',
        'mail' => 'M3 7l9 6 9-6',
        'users' => 'M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M17 14c2.1.6 3.5 2.4 3.5 4.6',
        'alert' => 'M12 8v5M12 17h.01',
    ];

    /** Inline SVG markup for a medallion icon, tinted to $accent where it has a fill. */
    public static function iconSvg(string $name, string $accent): string
    {
        if ($name === 'lock') {
            return '<svg width="26" height="26" viewBox="0 0 24 24" fill="none"><path d="M6 11V8a6 6 0 0 1 12 0v3" stroke="#fff" stroke-width="2" stroke-linecap="round"/><rect x="5" y="11" width="14" height="9" rx="2" fill="#fff"/></svg>';
        }
        if ($name === 'mail') {
            return '<svg width="26" height="26" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="14" rx="2.5" fill="#fff"/><path d="M3 7l9 6 9-6" stroke="'.$accent.'" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        }
        if ($name === 'alert') {
            return '<svg width="26" height="26" viewBox="0 0 24 24" fill="none"><path d="M12 3l9 16H3z" fill="#fff"/><path d="M12 8v5M12 17h.01" stroke="'.$accent.'" stroke-width="2" stroke-linecap="round"/></svg>';
        }

        $path = self::ICON_PATHS[$name] ?? self::ICON_PATHS['mail'];

        return '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="'.$path.'"/></svg>';
    }
}
