/**
 * The required mark (the asterisk) from a field's browser rules: `required` in its rules string.
 * The server's rules are the source of truth and reach the page as `clientRules()`.
 */
export const isRequired = (rules) => typeof rules === 'string' && /(^|\|)required(\||$)/.test(rules);

/** A field marked required when its rules say so (an explicit `required` wins). */
export const markRequired = (f) => ({ ...f, required: f.required ?? isRequired(f.rules) });

/** A whole ApexForm schema with every section's fields marked: `:schema="withRequired(schema)"`. */
export const withRequired = (schema) => ({
    ...schema,
    sections: (schema.sections ?? []).map((s) => ({ ...s, fields: (s.fields ?? []).map(markRequired) })),
});
