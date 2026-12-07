<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The host's per-tenant data carried with the snapshot (Core\Contracts\ExtendsSnapshot).
// A NEW dated migration, so it also runs on Pando (whose older `setting_baseline` column is
// left in place and retired when Pando's baseline moves to an extension).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(Model::prefixed('entitlement_snapshot'), function (Blueprint $table) {
            $table->json('extras')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table(Model::prefixed('entitlement_snapshot'), function (Blueprint $table) {
            $table->dropColumn('extras');
        });
    }
};
