<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 11 Manage My Booking: changes paid in full when saved, cancellation, airport drop-off. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->string('kind');                                  // dates, additions
            $table->string('status');                                // pending_payment, requested, applied, failed, canceled
            $table->json('payload');                                 // new times, extras, driver
            $table->json('quote');                                   // the new price, line by line
            $table->unsignedBigInteger('old_total_cents');
            $table->unsignedBigInteger('new_total_cents');
            $table->bigInteger('difference_cents');                  // + to pay, − to refund
            $table->string('source')->default('manage');             // manage (the renter), admin
            $table->dateTime('applied_at')->nullable();
            $table->timestamps();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('booking_change_id')->nullable()->after('reservation_hold_id')->constrained()->nullOnDelete();
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->dateTime('dropped_off_at')->nullable();          // airport self-service: the renter tapped "Car dropped off"
        });
    }

    public function down(): void
    {
        Schema::table('reservations', fn (Blueprint $table) => $table->dropColumn(['cancelled_at', 'cancel_reason', 'dropped_off_at']));
        Schema::table('payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('booking_change_id'));
        Schema::dropIfExists('booking_changes');
    }
};
