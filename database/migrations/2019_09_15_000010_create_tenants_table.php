<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// stancl's tenants table (not prefixed), with Cashier's customer columns and the
// suspension fields as real columns (see Tenant::getCustomColumns()).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspended_category')->nullable();
            $table->string('suspended_reason', 1000)->nullable();
            $table->string('suspended_by')->nullable();
            $table->timestamps();
            $table->json('data')->nullable();
            $table->string('stripe_id')->nullable()->index();
            $table->string('pm_type')->nullable();
            $table->string('pm_last_four', 4)->nullable();
            $table->timestamp('trial_ends_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
