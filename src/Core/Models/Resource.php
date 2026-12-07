<?php

namespace Apex\Landlord\Core\Models;

use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A catalogue resource: a countable, purchasable capacity (graduated tiers), e.g.
 * displays or users. Product-agnostic; usage is measured through the
 * `landlord.resources` model map.
 */
class Resource extends Model
{
    use SoftDeletes;

    protected $fillable = ['key', 'label', 'description', 'unit', 'section', 'sort_order'];
}
