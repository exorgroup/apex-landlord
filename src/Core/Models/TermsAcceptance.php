<?php

namespace Apex\Landlord\Core\Models;

/**
 * An immutable record of a Terms acceptance at signup. Written once at signup submit;
 * tenant_id is back-linked on provision.
 */
class TermsAcceptance extends Model
{
    protected $fillable = [
        'email',
        'document_key',
        'version',
        'accepted_at',
        'ip_address',
        'user_agent',
        'tenant_id',
    ];

    protected $casts = [
        'accepted_at' => 'datetime',
    ];

    /**
     * accepted_at is legal evidence of WHEN the Terms were accepted: once written it never
     * changes (the provisioning back-link may only add tenant_id). The column has an
     * explicit default, so the database never rewrites it either (U15-6a).
     */
    protected static function booted(): void
    {
        static::updating(function (self $acceptance) {
            if ($acceptance->getOriginal('accepted_at') !== null && $acceptance->isDirty('accepted_at')) {
                throw new \LogicException('A Terms acceptance date is immutable once recorded.');
            }
        });
    }
}
