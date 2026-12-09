<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extras and their own inventory (Notion I2). How prices add up (per day / per trip) is rule 14,
 * so it is not stored per extra. A null price shows "Price to be confirmed".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addons', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('icon')->nullable();       // Figma icon: child-seat, beach-chair, cooler, umbrella
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedBigInteger('price_cents')->nullable();
            $table->unsignedBigInteger('max_charge_cents')->nullable();
            $table->unsignedTinyInteger('max_per_reservation')->nullable();
            $table->boolean('tracks_units')->default(true);
            $table->boolean('taxable')->default(true);
            $table->boolean('shown_online')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('addon_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('addon_id')->constrained()->cascadeOnDelete();
            $table->string('label');                  // "Seat #3"
            $table->string('kind')->nullable();       // Figma "Type": Rear-facing, Booster, ...
            $table->string('serial')->nullable();
            $table->string('status')->default('available');
            $table->date('expires_on')->nullable();   // car seats expire
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['addon_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addon_units');
        Schema::dropIfExists('addons');
    }
};
