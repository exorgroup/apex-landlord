<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Model::prefixed('legal_documents'), function (Blueprint $table) {
            $table->id();
            $table->string('key', 30);
            $table->string('title');
            $table->string('version', 20);
            $table->date('effective_date')->nullable();
            $table->longText('body');
            $table->boolean('is_current')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['key', 'version']);
            $table->index(['key', 'is_current']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Model::prefixed('legal_documents'));
    }
};
