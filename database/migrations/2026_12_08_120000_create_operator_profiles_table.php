<?php

use Apex\Landlord\Core\Models\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An operator's profile beyond the host's users row (name, email): first name and surname,
 * contact details, internal notes and a photo. The package's own table, so a host never has to
 * change its users table; `users.name` is kept as "First Surname" for everything else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(Model::prefixed('operator_profiles'), function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 64)->unique();   // a string, so a host with uuid keys fits too
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('country')->nullable();
            $table->text('comments')->nullable();
            $table->string('avatar_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Model::prefixed('operator_profiles'));
    }
};
