<?php

namespace Apex\Landlord\Http\Controllers;

use Apex\Landlord\Core\Models\LegalDocument;
use Illuminate\Contracts\View\View;

// update05 — public legal pages (central domains, unauthenticated). Server-rendered on the
// dark marketing site, styled like a resource article, with a cross-link block to the other
// three documents. Content is the current published version of each LegalDocument.
class LegalController extends Controller
{
    public const LABELS = [
        'terms' => 'Terms and Conditions',
        'privacy' => 'Privacy Policy',
        'aup' => 'Acceptable Use Policy',
        'dpa' => 'Data Processing Agreement',
    ];

    public function show(string $key): View
    {
        abort_unless(in_array($key, LegalDocument::KEYS, true), 404);
        $doc = LegalDocument::current($key);
        abort_unless($doc, 404);

        // The other three documents, for the cross-link "Related documents" block.
        $related = [];
        foreach (LegalDocument::KEYS as $k) {
            if ($k === $key) {
                continue;
            }
            $related[] = ['key' => $k, 'title' => self::LABELS[$k], 'path' => url(LegalDocument::PATHS[$k])];
        }

        return view((string) config('landlord.legal.view', 'landlord::legal.show'), [
            'label' => self::LABELS[$key],
            'title' => $doc->title,
            'version' => $doc->version,
            'effectiveDate' => optional($doc->effective_date)->format('j F Y'),
            'body' => $doc->body,
            'related' => $related,
        ]);
    }
}
