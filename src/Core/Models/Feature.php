<?php

namespace Apex\Landlord\Core\Models;

use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A catalogue feature: a tier-set capability, boolean or numeric. Product-agnostic;
 * each app seeds its own set.
 */
class Feature extends Model
{
    use SoftDeletes;

    public const TYPES = ['boolean', 'number'];

    protected $fillable = ['key', 'label', 'description', 'type', 'globally_enabled', 'unit', 'section', 'sort_order'];

    protected function casts(): array
    {
        return ['globally_enabled' => 'boolean'];
    }
}
