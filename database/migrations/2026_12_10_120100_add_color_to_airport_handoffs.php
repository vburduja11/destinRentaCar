<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fleet records carry no color: staff write it on the handoff so the renter can spot the car. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('airport_handoffs', function (Blueprint $table) {
            $table->string('color', 40)->nullable()->after('parking');
        });
    }

    public function down(): void
    {
        Schema::table('airport_handoffs', fn (Blueprint $table) => $table->dropColumn('color'));
    }
};
