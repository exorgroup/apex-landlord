{{-- Branded, email-safe shell (table layout + inline styles) — ported from
     the APEX email design. Chrome (accent/badge/icon/heading/cta) comes from
     App\Support\EmailStyles; $bodyHtml is the operator-edited copy. --}}
@php
    $ink = '#1A2233'; $body = '#4A5568'; $mut = '#8A94A6'; $line = '#E6E9EF';
    $card = '#FFFFFF'; $soft = '#F4F7FC'; $blueDark = '#073C9F';
    $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
    $facts = $facts ?? [];
    $cta = $cta ?? null;
    $preheader = $preheader ?? '';
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:0;background:#EEF1F6;">
    <div style="background:#EEF1F6;padding:32px 16px;font-family:{{ $font }};">
        <div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $preheader }}</div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;"><tbody>
            {{-- brand --}}
            <tr><td style="padding:4px 8px 22px 8px;">
                <table role="presentation" cellpadding="0" cellspacing="0"><tbody><tr>
                    {{-- The PNG, not the SVG: Outlook's desktop client renders HTML through Word,
                         which has no SVG support, and Gmail strips it. Absolute URL because a mail
                         client fetches this from anywhere.

                         BLOCKED-IMAGE FALLBACK (Outlook and Gmail block by default): the alt text
                         is a lambda — &#923; — so a blocked image degrades to a white inverted V
                         on the black tile rather than a broken-image box. The font properties are
                         on the <img> because most clients style alt text from the image's own
                         inline style. Safe for screen readers even though the alt is a glyph: the
                         brand NAME is real text in the next cell, so nothing is lost.

                         Outlook may still draw its own placeholder and ignore the styling — that
                         one is not controllable without VML. --}}
                    <td style="width:38px;height:38px;border-radius:10px;background:#000000;text-align:center;vertical-align:middle;"><img src="{{ config('landlord.branding.logo_url') }}" width="38" height="38" alt="&#923;" style="display:block;width:38px;height:38px;border:0;border-radius:10px;object-fit:contain;color:#ffffff;font-family:Arial,Helvetica,sans-serif;font-size:24px;font-weight:800;line-height:38px;text-align:center;" /></td>
                    <td style="padding-left:11px;vertical-align:middle;">
                        <div style="font-size:16px;font-weight:700;color:{{ $ink }};line-height:1;">{{ config('landlord.branding.name') }}</div>
                        <div style="font-size:10px;letter-spacing:1.5px;text-transform:uppercase;color:{{ $mut }};margin-top:3px;">Digital Signage</div>
                    </td>
                </tr></tbody></table>
            </td></tr>

            {{-- card --}}
            <tr><td style="background:{{ $card }};border-radius:14px;border:1px solid {{ $line }};overflow:hidden;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tbody>
                    <tr><td style="height:5px;background:linear-gradient(90deg,{{ $accent }},{{ $blueDark }});font-size:0;line-height:5px;">&nbsp;</td></tr>
                    <tr><td style="padding:36px 44px 8px 44px;">
                        <table role="presentation" cellpadding="0" cellspacing="0"><tbody><tr>
                            <td style="width:54px;height:54px;border-radius:14px;background:{{ $accent }};text-align:center;vertical-align:middle;">{!! $iconSvg !!}</td>
                        </tr></tbody></table>
                        <div style="display:inline-block;margin-top:22px;font-size:11px;font-weight:700;letter-spacing:1px;text-transform:uppercase;color:{{ $accent }};background:{{ $accentSoft }};padding:5px 11px;border-radius:999px;">{{ $badge }}</div>
                        <h1 style="margin:14px 0 0 0;font-size:26px;line-height:1.2;font-weight:700;color:{{ $ink }};letter-spacing:-0.5px;">{{ $heading }}</h1>
                    </td></tr>

                    {{-- operator copy --}}
                    <tr><td style="padding:18px 44px 0 44px;font-size:15px;line-height:1.65;color:{{ $body }};">{!! $bodyHtml !!}</td></tr>

                    {{-- facts --}}
                    @if (! empty($facts))
                    <tr><td style="padding:24px 44px 0 44px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $soft }};border-radius:10px;border:1px solid {{ $line }};"><tbody>
                            @foreach ($facts as $i => $f)
                            @php $bb = $i < count($facts) - 1 ? '1px solid '.$line : 'none'; @endphp
                            <tr>
                                <td style="padding:12px 16px;font-size:13px;color:{{ $mut }};border-bottom:{{ $bb }};">{{ $f[0] }}</td>
                                <td style="padding:12px 16px;font-size:13px;color:{{ $ink }};font-weight:600;text-align:right;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;border-bottom:{{ $bb }};">{{ $f[1] }}</td>
                            </tr>
                            @endforeach
                        </tbody></table>
                    </td></tr>
                    @endif

                    {{-- CTA --}}
                    @if ($cta && ! empty($cta['url']))
                    <tr><td style="padding:28px 44px 6px 44px;">
                        <table role="presentation" cellpadding="0" cellspacing="0"><tbody><tr>
                            <td style="border-radius:10px;background:{{ $accent }};">
                                <a href="{{ $cta['url'] }}" style="display:inline-block;padding:14px 30px;font-size:15px;font-weight:700;color:#fff;text-decoration:none;border-radius:10px;">{{ $cta['label'] }} &rarr;</a>
                            </td>
                        </tr></tbody></table>
                    </td></tr>
                    {{-- fallback link --}}
                    <tr><td style="padding:16px 44px 0 44px;">
                        <p style="margin:0;font-size:12px;line-height:1.6;color:{{ $mut }};">Or paste this link into your browser:</p>
                        <p style="margin:5px 0 0 0;font-size:12px;line-height:1.5;color:{{ $accent }};word-break:break-all;">{{ $cta['url'] }}</p>
                    </td></tr>
                    @endif

                    <tr><td style="padding:24px 44px 36px 44px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tbody><tr><td style="border-top:1px solid {{ $line }};padding-top:18px;">
                            <p style="margin:0;font-size:12px;line-height:1.6;color:{{ $mut }};">If you didn’t expect this email, you can safely ignore it.</p>
                        </td></tr></tbody></table>
                    </td></tr>
                </tbody></table>
            </td></tr>

            {{-- footer --}}
            <tr><td style="padding:26px 24px 8px 24px;text-align:center;">
                <p style="margin:10px 0 0 0;font-size:11px;color:{{ $mut }};line-height:1.6;">
                    {{ config('landlord.branding.name') }} is a product of {{ config('landlord.branding.company') }}.<br>
                    © {{ date('Y') }} {{ config('landlord.branding.company') }} · You’re receiving this because you have an {{ config('landlord.branding.name') }} account.
                </p>
            </td></tr>
        </tbody></table>
    </div>
</body>
</html>
