<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Model::prefixed('pending_downgrades'), function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->index();
            $table->string('resource_key', 40);
            $table->unsignedInteger('target_qty');
            $table->timestamp('effective_at')->useCurrent();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'resource_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Model::prefixed('pending_downgrades'));
    }
};
