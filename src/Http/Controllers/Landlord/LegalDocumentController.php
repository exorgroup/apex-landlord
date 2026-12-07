<?php

namespace Apex\Landlord\Http\Controllers\Landlord;

use Apex\Landlord\Http\Controllers\Controller;
use Apex\Landlord\Http\Requests\SaveLegalDocumentRequest;
use Apex\Landlord\Core\Models\LegalDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

// update05 — landlord Legal manager. Edit + version the four legal documents in a
// TinyMCE editor. One published row (is_current) per key; saving the current version
// updates in place, saving a new version inserts a new row and republishes.
class LegalDocumentController extends Controller
{
    private const LABELS = LegalDocument::LABELS;

    public function index(): Response
    {
        $docs = array_map(function (string $key) {
            $d = LegalDocument::current($key);

            return [
                'key' => $key,
                'label' => self::LABELS[$key],
                'title' => $d?->title,
                'version' => $d?->version,
                'effective_date' => optional($d?->effective_date)->toDateString(),
                'published_at' => optional($d?->published_at)->toDateString(),
                'public_path' => LegalDocument::PATHS[$key],
            ];
        }, LegalDocument::KEYS);

        return Inertia::render(config('landlord.pages.legal', 'Landlord/Legal/Index'), ['docs' => $docs]);
    }

    public function edit(string $key): Response
    {
        abort_unless(in_array($key, LegalDocument::KEYS, true), 404);
        // A document never published yet opens as its empty first version (a new app has none).
        $d = LegalDocument::current($key) ?? new LegalDocument(['title' => self::LABELS[$key], 'version' => '1.0', 'body' => '']);

        return Inertia::render(config('landlord.pages.legal_edit', 'Landlord/Legal/Edit'), [
            'doc' => [
                'key' => $key,
                'label' => self::LABELS[$key],
                'title' => $d->title,
                'version' => $d->version,
                'effective_date' => optional($d->effective_date)->toDateString(),
                'body' => $d->body,
                'public_path' => LegalDocument::PATHS[$key],
                'published' => $d->exists,
            ],
            'rules' => SaveLegalDocumentRequest::clientRules(),
        ]);
    }

    public function save(SaveLegalDocumentRequest $request, string $key): RedirectResponse
    {
        abort_unless(in_array($key, LegalDocument::KEYS, true), 404);
        $data = $request->validated();
        $current = LegalDocument::current($key);

        if ($current && $current->version === $data['version']) {
            // Same version → correct the current document in place.
            $current->update($data);
            $msg = "{$current->title} saved.";
        } else {
            // New version → republish (unpublish siblings for this key, insert current).
            DB::connection(LegalDocument::centralConnection())->transaction(function () use ($key, $data) {
                LegalDocument::where('key', $key)->update(['is_current' => false]);
                LegalDocument::create($data + ['key' => $key, 'is_current' => true, 'published_at' => now()]);
            });
            $msg = "{$data['title']} v{$data['version']} published.";
        }

        return redirect()->route('landlord.legal.index')->with('success', $msg);
    }
}
