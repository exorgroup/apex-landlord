<?php

namespace Apex\Landlord\Http\Requests;

use Apex\Landlord\Core\Models\LegalDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// update05 — validate a legal-document save (landlord TinyMCE editor, §2). Route is
// gated `manage legal`. A save with the CURRENT version updates in place; a new version
// string inserts a new row (must not collide with an existing version for this key).
class SaveLegalDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware: permission:manage legal
    }

    public function rules(): array
    {
        $key = $this->route('key');
        $current = LegalDocument::current($key);

        return [
            'title' => ['required', 'string', 'max:255'],
            'version' => [
                'required', 'string', 'max:20',
                Rule::unique(LegalDocument::class, 'version')
                    ->where('key', $key)
                    ->ignore($current?->getKey()), // allow saving the current version in place
            ],
            'effective_date' => ['nullable', 'date'],
            'body' => ['required', 'string'],
        ];
    }

    /** The form's rules for the browser; the per-document unique version reaches it through Precognition. */
    public static function clientRules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'version' => 'required|string|max:20',
            'body' => 'required|string',
        ];
    }

    public function messages(): array
    {
        return [
            'version.unique' => 'That version already exists for this document — use a new version number to publish a new one.',
        ];
    }
}
