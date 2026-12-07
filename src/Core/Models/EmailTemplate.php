<?php

namespace Apex\Landlord\Core\Models;

/**
 * Operator-managed email template. `key` is fixed (wired to code); operators edit
 * subject/body. `variables` documents the {{ tokens }} the template supports.
 */
class EmailTemplate extends Model
{
    protected $fillable = ['key', 'name', 'description', 'subject', 'body', 'variables'];

    protected function casts(): array
    {
        return ['variables' => 'array'];
    }

    /**
     * Insert the package's default templates whose key is missing. Never overwrites an
     * existing row, so operator edits survive; a later package version adds templates
     * with a new migration calling this.
     */
    public static function seedMissing(): void
    {
        $existing = static::query()->pluck('key')->all();

        foreach (require __DIR__.'/../../../database/data/email_templates.php' as $template) {
            if (! in_array($template['key'], $existing, true)) {
                static::create($template);
            }
        }
    }
}
