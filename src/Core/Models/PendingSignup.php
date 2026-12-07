<?php

namespace Apex\Landlord\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A parked self-serve signup awaiting email verification. Lives only until the owner
 * verifies (then it is consumed) or it expires.
 */
class PendingSignup extends Model
{
    protected $fillable = [
        'token', 'company_name', 'subdomain', 'owner_name', 'owner_email',
        'password_hash', 'plan_id', 'cycle', 'addons', 'coupon_code', 'verified_at', 'expires_at',
        // update03 — the private access code redeemed at signup (consumed on payment).
        'access_code',
    ];

    protected function casts(): array
    {
        return [
            'addons' => 'array',
            'verified_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
