<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// U15-15: the licence as the tenant sees it, so tenant-side code (and players, via the host)
// read it without asking central. `licence_valid_until` null = no expiry (free / comped).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(Model::prefixed('entitlement_snapshot'), function (Blueprint $table) {
            $table->string('licence_state', 16)->default('active');
            $table->timestamp('licence_valid_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table(Model::prefixed('entitlement_snapshot'), fn (Blueprint $table) => $table->dropColumn(['licence_state', 'licence_valid_until']));
    }
};
