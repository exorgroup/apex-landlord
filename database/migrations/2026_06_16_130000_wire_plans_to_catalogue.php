<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The plan ↔ catalogue pivots: feature values and resource tier schedules.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Model::prefixed('plan_feature'), function (Blueprint $table) {
            $table->foreignId('plan_id')->constrained(Model::prefixed('plans'))->cascadeOnDelete();
            $table->foreignId('feature_id')->constrained(Model::prefixed('features'))->cascadeOnDelete();
            $table->string('value')->nullable();
            $table->primary(['plan_id', 'feature_id']);
        });

        Schema::create(Model::prefixed('plan_resource'), function (Blueprint $table) {
            $table->foreignId('plan_id')->constrained(Model::prefixed('plans'))->cascadeOnDelete();
            $table->foreignId('resource_id')->constrained(Model::prefixed('resources'))->cascadeOnDelete();
            $table->json('tiers')->nullable();
            $table->string('stripe_price_monthly_id')->nullable();
            $table->string('stripe_price_annual_id')->nullable();
            $table->primary(['plan_id', 'resource_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Model::prefixed('plan_resource'));
        Schema::dropIfExists(Model::prefixed('plan_feature'));
    }
};
