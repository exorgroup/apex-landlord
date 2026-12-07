<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// U15-15 (update13 Part A): licence enforcement on stancl's `tenants` table. The STATE is
// derived (LicenceState), these are its inputs. A NEW dated migration: it runs on Pando too.
return new class extends Migration
{
    private const COLUMNS = ['payment_failed_at', 'grace_reminded_at', 'paid_through', 'billing_report_email'];

    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            foreach (['payment_failed_at', 'grace_reminded_at', 'paid_through'] as $column) {
                if (! Schema::hasColumn('tenants', $column)) {
                    $table->timestamp($column)->nullable();   // first failed attempt / reminder sent / paid period end
                }
            }
            if (! Schema::hasColumn('tenants', 'billing_report_email')) {
                $table->string('billing_report_email')->nullable();   // landlord-side billing alerts for this tenant
            }
        });
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
};
