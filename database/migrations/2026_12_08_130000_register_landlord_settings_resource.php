<?php

use Apex\Autentica\Core\Models\Group;
use Apex\Autentica\Core\Models\SystemResource;
use Apex\Landlord\Core\Operators\LandlordResources;
use Illuminate\Database\Migrations\Migration;

// 0.1.2: the Settings page's resource (`landlord_settings`). An existing Landlord Administrators
// group is granted it, as it holds every landlord permission.
return new class extends Migration
{
    public function up(): void
    {
        LandlordResources::register();

        if ($admins = Group::where('name', LandlordResources::ADMIN_GROUP)->first()) {
            $admins->grantPermission(SystemResource::where('identifier', 'landlord_settings')->firstOrFail(), LandlordResources::STANDARD_ACTIONS);
        }
    }

    public function down(): void
    {
        // Resources carry grants; removing them is an operator decision, not a rollback.
    }
};
