<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The host's own daily counts (Core\Contracts\CollectsMetrics). A NEW dated migration, so it
// also runs on Pando, whose older `active_displays` column is retired once its display count
// moves to a collector.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(Model::prefixed('platform_metrics'), function (Blueprint $table) {
            $table->json('extras')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table(Model::prefixed('platform_metrics'), function (Blueprint $table) {
            $table->dropColumn('extras');
        });
    }
};
