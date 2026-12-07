<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Model::prefixed('platform_metrics'), function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->unsignedInteger('tenants')->default(0);
            $table->unsignedInteger('paid_subs')->default(0);
            $table->unsignedInteger('free_subs')->default(0);
            $table->unsignedBigInteger('mrr_cents')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Model::prefixed('platform_metrics'));
    }
};
