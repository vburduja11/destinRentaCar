<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The owner enters how far each place is from the office; the place pages show it only once it is set. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->unsignedSmallInteger('drive_miles')->nullable()->after('longitude');
            $table->unsignedSmallInteger('drive_minutes')->nullable()->after('drive_miles');
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropColumn(['drive_miles', 'drive_minutes']);
        });
    }
};
