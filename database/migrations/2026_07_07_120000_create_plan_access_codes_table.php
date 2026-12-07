<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Model::prefixed('plan_access_codes'), function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->index()->constrained(Model::prefixed('plans'))->cascadeOnDelete();
            $table->string('code', 10)->unique();
            $table->string('email')->index();
            $table->timestamp('expires_at')->useCurrent();
            $table->timestamp('used_at')->nullable();
            $table->string('used_by_tenant_id')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Model::prefixed('plan_access_codes'));
    }
};
