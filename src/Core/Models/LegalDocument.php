<?php

namespace Apex\Landlord\Core\Models;

use Illuminate\Database\Eloquent\Builder;

/**
 * A versioned legal document. One published row (is_current) per key is the live
 * version served on the public pages and referenced by acceptances.
 */
class LegalDocument extends Model
{
    public const KEYS = ['terms', 'privacy', 'aup', 'dpa'];

    /** What each document is called (the console's list, the signup page's links and dialog). */
    public const LABELS = [
        'terms' => 'Terms and Conditions',
        'privacy' => 'Privacy Policy',
        'aup' => 'Acceptable Use Policy',
        'dpa' => 'Data Processing Agreement',
    ];

    // key => public route path (kept here so the seeder can cross-link without the
    // named routes existing yet, and the UI has one source of truth).
    public const PATHS = [
        'terms' => '/legal/terms',
        'privacy' => '/legal/privacy',
        'aup' => '/legal/acceptable-use',
        'dpa' => '/legal/dpa',
    ];

    protected $fillable = [
        'key',
        'title',
        'version',
        'effective_date',
        'body',
        'is_current',
        'published_at',
    ];

    protected $casts = [
        'effective_date' => 'date',
        'is_current' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_current', true);
    }

    // The live (published) document for a key, or null.
    public static function current(string $key): ?self
    {
        return static::query()->published()->where('key', $key)->first();
    }
}
