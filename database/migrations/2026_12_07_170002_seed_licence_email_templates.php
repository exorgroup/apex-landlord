<?php

use Apex\Landlord\Core\Models\EmailTemplate;
use Illuminate\Database\Migrations\Migration;

// U15-15: payment failed / grace reminder / lapsed / restored. Seeds only what is missing.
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
