<?php

use Apex\Landlord\Core\Models\EmailTemplate;
use Illuminate\Database\Migrations\Migration;

// U15-14: the operator alert for a failed checkout. Seeds only what is missing.
return new class extends Migration
{
    public function up(): void
    {
        EmailTemplate::seedMissing();
    }

    public function down(): void
    {
        // operator-editable content: not removed on rollback
    }
};
