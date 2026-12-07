<?php

use Apex\Landlord\Core\Operators\LandlordResources;
use Illuminate\Database\Migrations\Migration;

// The landlord's protected resources in apex-autentica (central). In a migration so every
// deploy has them; it runs after autentica's own 2024_* tables. A later package version adds
// resources with a NEW migration calling register() again (it is idempotent).
return new class extends Migration
{
    public function up(): void
    {
        LandlordResources::register();
    }

    public function down(): void
    {
        // Resources carry grants; removing them is an operator decision, not a rollback.
    }
};
