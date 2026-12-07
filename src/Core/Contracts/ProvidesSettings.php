<?php

namespace Apex\Landlord\Core\Contracts;

/**
 * A tab on the console's Settings page, registered in `landlord.settings.sections` (the package's
 * own Platform tab is one; a host adds its own, e.g. Pando's tenant Security and Media baseline).
 *
 * Every tab saves through one form, so field keys must be unique across all registered tabs.
 * The server rules are the source of truth; `fields()` may carry each field's browser rules
 * (`'rules' => 'required|integer|min:0'`), which must be a subset of `rules()`.
 */
interface ProvidesSettings
{
    /** Unique among tabs; the tab's id. */
    public function key(): string;

    public function label(): string;

    /** An ApexIcon (Material Symbols) name. */
    public function icon(): string;

    /** One line under the tab's fields' heading, or null. */
    public function description(): ?string;

    /** ApexForm field definitions (key, label, type, help, rules, span, min, options…). */
    public function fields(): array;

    /** Current values, keyed like fields(). */
    public function values(): array;

    /** Laravel validation rules, keyed like fields(). */
    public function rules(): array;

    /** Store the validated values of THIS tab's fields. */
    public function save(array $validated): void;
}
