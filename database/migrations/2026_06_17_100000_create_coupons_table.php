<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Model::prefixed('coupons'), function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 64);
            $table->string('discount_type', 16);
            $table->decimal('percent_off', 5, 2)->nullable();
            $table->unsignedInteger('amount_off')->nullable();
            $table->string('currency', 3)->default('eur');
            $table->string('duration', 16)->default('once');
            $table->unsignedInteger('duration_in_months')->nullable();
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->json('plan_ids')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('stripe_coupon_id')->nullable();
            $table->string('stripe_promotion_code_id')->nullable();
            $table->string('stripe_sig')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Model::prefixed('coupons'));
    }
};
