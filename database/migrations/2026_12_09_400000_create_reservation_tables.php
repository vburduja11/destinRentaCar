<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 4: what availability needs. Customers, drivers and payments join these in later phases.
 * Times are UTC. Money is integer cents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_hours', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('weekday')->unique(); // 0 = Sunday, Central Time
            $table->boolean('is_closed')->default(false);
            $table->string('opens_at', 5)->nullable();        // HH:MM
            $table->string('closes_at', 5)->nullable();
            $table->timestamps();
        });

        Schema::create('closures', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();   // DRC-10458
            $table->string('status');                         // pending_payment, confirmed, checked_out, returned, closed, cancelled, no_show
            $table->string('source')->default('web');         // web, phone, walk_in
            $table->foreignId('vehicle_class_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('pickup_at');
            $table->dateTime('return_at');
            $table->foreignId('pickup_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('return_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->string('pickup_address')->nullable();
            $table->char('pickup_zip', 5)->nullable();
            $table->string('return_address')->nullable();
            $table->char('return_zip', 5)->nullable();
            $table->unsignedSmallInteger('days');
            $table->unsignedBigInteger('subtotal_cents')->default(0);
            $table->unsignedBigInteger('tax_cents')->default(0);
            $table->unsignedBigInteger('total_cents')->default(0);
            $table->json('quote')->nullable();                // the lines as priced, so a later price change never alters this booking
            $table->timestamps();
            $table->index(['vehicle_class_id', 'status', 'pickup_at', 'return_at'], 'reservations_availability_idx');
        });

        Schema::create('reservation_addons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('addon_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedBigInteger('amount_cents')->default(0);
            $table->timestamps();
        });

        Schema::create('reservation_holds', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique();
            $table->string('session_id')->nullable()->index();
            $table->foreignId('vehicle_class_id')->constrained()->cascadeOnDelete();
            $table->dateTime('pickup_at');
            $table->dateTime('return_at');
            $table->json('trip');                             // places, extras, drivers: enough to rebuild the trip
            $table->unsignedBigInteger('total_cents');
            $table->dateTime('expires_at');
            $table->dateTime('released_at')->nullable();
            $table->dateTime('converted_at')->nullable();
            $table->timestamps();
            $table->index(['vehicle_class_id', 'expires_at']);
        });

        Schema::create('reservation_hold_addons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_hold_id')->constrained()->cascadeOnDelete();
            $table->foreignId('addon_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_hold_addons');
        Schema::dropIfExists('reservation_holds');
        Schema::dropIfExists('reservation_addons');
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('closures');
        Schema::dropIfExists('business_hours');
    }
};
