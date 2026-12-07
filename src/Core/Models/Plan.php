<?php

namespace Apex\Landlord\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A plan in the central catalogue. Entitlements are normalised pivots to the
 * catalogue: features (typed values) and resources (graduated tier schedule).
 * Stripe ids are set by the billing layer.
 */
class Plan extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'is_free',
        'is_published',
        'is_popular',
        'is_custom',
        'color',
        'base_price_monthly',
        'base_price_annual',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_free' => 'boolean',
            'is_published' => 'boolean',
            'is_popular' => 'boolean',
            'is_custom' => 'boolean',
            'base_price_monthly' => 'decimal:2',
            'base_price_annual' => 'decimal:2',
        ];
    }

    /** Brand colour for charts/badges: a stable palette by sort order, free plans neutral grey. */
    public function getDisplayColorAttribute(): string
    {
        if ($this->color) {
            return $this->color;
        }
        if ($this->is_free) {
            return '#94A3B8';
        }
        $palette = ['#3B7FFE', '#0B5FFF', '#137C4A', '#C24A06', '#7C3AED', '#0891B2'];

        return $palette[($this->sort_order ?? 0) % count($palette)];
    }

    public function features(): BelongsToMany
    {
        return $this->belongsToMany(Feature::class, static::prefixed('plan_feature'))->withPivot('value');
    }

    public function resources(): BelongsToMany
    {
        return $this->belongsToMany(Resource::class, static::prefixed('plan_resource'))
            ->withPivot(['tiers', 'stripe_price_monthly_id', 'stripe_price_annual_id']);
    }

    /** Private, single-use, email-bound access codes for a custom plan. */
    public function accessCodes(): HasMany
    {
        return $this->hasMany(PlanAccessCode::class);
    }
}
