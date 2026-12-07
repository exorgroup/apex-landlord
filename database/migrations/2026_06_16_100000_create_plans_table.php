<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// VAT is not here: it is computed by Stripe Tax, and the reference rates come from
// apex-locale (D14).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Model::prefixed('plans'), function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->boolean('is_free')->default(false);
            $table->boolean('is_published')->default(false);
            $table->boolean('is_popular')->default(false);
            $table->string('color', 9)->nullable();
            $table->boolean('is_custom')->default(false);
            $table->decimal('base_price_monthly', 8, 2)->default(0);
            $table->decimal('base_price_annual', 8, 2)->default(0);
            $table->string('stripe_product_id')->nullable();
            $table->string('stripe_price_monthly_id')->nullable();
            $table->string('stripe_price_annual_id')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Model::prefixed('plans'));
    }
};
