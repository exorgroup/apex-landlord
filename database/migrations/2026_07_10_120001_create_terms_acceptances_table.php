<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Model::prefixed('terms_acceptances'), function (Blueprint $table) {
            $table->id();
            $table->string('email')->index();
            $table->string('document_key', 30)->default('terms');
            $table->string('version', 20);
            $table->timestamp('accepted_at')->useCurrent();   // explicit default: see the timestamp guard test
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('tenant_id')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Model::prefixed('terms_acceptances'));
    }
};
