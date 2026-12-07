<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// TENANT database: the one-row cache of the tenant's plan entitlements.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Model::prefixed('entitlement_snapshot'), function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();         // always 1
            $table->unsignedBigInteger('plan_id')->nullable();    // central plan id (no FK: cross-DB)
            $table->string('plan_name')->nullable();
            $table->string('plan_slug')->nullable();
            $table->string('cycle')->nullable();                  // monthly | annual | null
            $table->string('status')->default('none');            // subscription stripe_status | none
            $table->json('features')->nullable();                 // { key: true | number }
            $table->json('limits')->nullable();                   // { resourceKey: base + add-ons }
            $table->string('storage_unit', 32)->nullable();
            $table->string('pending_plan_name')->nullable();
            $table->string('pending_cycle')->nullable();
            $table->json('pending_features')->nullable();
            $table->json('pending_limits')->nullable();
            $table->timestamp('pending_effective_at')->nullable();
            $table->timestamp('synced_at')->nullable();           // last mirror from central
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Model::prefixed('entitlement_snapshot'));
    }
};
