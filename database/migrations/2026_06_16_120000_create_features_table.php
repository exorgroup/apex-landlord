<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Catalogue: product-agnostic; each app seeds its own set. `key` uniqueness among
// live rows is enforced by the Form Requests (soft-delete aware), not an index.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Model::prefixed('features'), function (Blueprint $table) {
            $table->id();
            $table->string('key', 64);
            $table->string('label');
            $table->text('description')->nullable();
            $table->string('type', 16)->default('boolean');
            $table->boolean('globally_enabled')->default(true);
            $table->string('unit', 32)->nullable();
            $table->string('section', 64)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Model::prefixed('features'));
    }
};
