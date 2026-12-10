<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec §15: where staff parked the car at the airport and where the keys are. The key code is stored encrypted. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('airport_handoffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->unique()->constrained();
            $table->string('parking');                 // lot, row and spot
            $table->string('key_spot');
            $table->text('key_code')->nullable();      // encrypted
            $table->foreignId('recorded_by')->constrained('users');
            $table->dateTime('recorded_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('airport_handoffs');
    }
};
