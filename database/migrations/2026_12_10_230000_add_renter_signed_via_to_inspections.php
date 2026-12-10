<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How the renter acknowledged the condition report: drawn on the iPad (null) or 'agreement_online' (owner, Dec 10). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->string('renter_signed_via', 32)->nullable()->after('renter_absent');
        });
    }

    public function down(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->dropColumn('renter_signed_via');
        });
    }
};
