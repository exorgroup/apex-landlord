<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Model::prefixed('pending_signups'), function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->string('company_name');
            $table->string('subdomain')->index();
            $table->string('owner_name');
            $table->string('owner_email');
            $table->string('password_hash');
            $table->unsignedBigInteger('plan_id');
            $table->string('cycle');
            $table->json('addons')->nullable();
            $table->string('coupon_code')->nullable();
            $table->string('access_code', 10)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Model::prefixed('pending_signups'));
    }
};
