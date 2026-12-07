<?php

namespace Apex\Landlord\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A private, single-use, email-bound access code that reveals a bespoke (is_custom)
 * plan in the signup wizard. Consumed on payment.
 */
class PlanAccessCode extends Model
{
    protected $fillable = [
        'plan_id', 'code', 'email', 'expires_at', 'used_at', 'used_by_tenant_id', 'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    // Usable right now: not consumed, not revoked, not expired.
    public function isRedeemable(): bool
    {
        return $this->used_at === null
            && $this->revoked_at === null
            && $this->expires_at?->isFuture();
    }

    // Case-insensitive match against the bound email.
    public function matchesEmail(?string $email): bool
    {
        return $email !== null && strcasecmp(trim($email), (string) $this->email) === 0;
    }

    // active | used | revoked | expired — for the landlord list.
    public function status(): string
    {
        if ($this->used_at) {
            return 'used';
        }
        if ($this->revoked_at) {
            return 'revoked';
        }
        if ($this->expires_at && $this->expires_at->isPast()) {
            return 'expired';
        }

        return 'active';
    }

    // Mint a unique 10-char code (unambiguous charset — no 0/O/1/I/L) bound to an email,
    // valid for 10 days.
    public static function mint(Plan $plan, string $email): self
    {
        return static::create([
            'plan_id' => $plan->id,
            'code' => static::uniqueCode(),
            'email' => strtolower(trim($email)),
            'expires_at' => now()->addDays(10),
        ]);
    }

    private static function uniqueCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $len = strlen($alphabet);

        do {
            $code = '';
            for ($i = 0; $i < 10; $i++) {
                $code .= $alphabet[random_int(0, $len - 1)];
            }
        } while (static::where('code', $code)->exists());

        return $code;
    }
}
