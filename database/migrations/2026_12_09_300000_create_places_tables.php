<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Places and delivery (Notion I2). Destin: office + VPS/ECP/DTS airports + custom address. No hotels. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable()->unique(); // office, vps, ecp, dts: matches rule 15 "Places offered"
            $table->string('type');                        // office, airport, address
            $table->string('name');
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city')->nullable();
            $table->string('state', 2)->default('FL');
            $table->char('zip', 5)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('fee_type');                    // free, flat, zone, quote
            $table->unsignedBigInteger('delivery_fee_cents')->nullable();   // null = rule 15 airport fee
            $table->unsignedBigInteger('collection_fee_cents')->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['is_active', 'sort']);
        });

        Schema::create('zip_codes', function (Blueprint $table) {
            $table->char('zip', 5)->primary();
            $table->string('city')->nullable();
            $table->string('county')->nullable();
            $table->string('state', 2)->default('FL');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->timestamps();
        });

        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('min_miles', 6, 2);
            $table->decimal('max_miles', 6, 2);
            $table->unsignedBigInteger('delivery_fee_cents')->nullable();
            $table->unsignedBigInteger('collection_fee_cents')->nullable();
            $table->unsignedBigInteger('after_hours_fee_cents')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['is_active', 'min_miles']);
        });

        Schema::create('delivery_zone_zips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_zone_id')->constrained()->cascadeOnDelete();
            $table->char('zip', 5)->unique(); // staff force a ZIP into one zone
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_zone_zips');
        Schema::dropIfExists('delivery_zones');
        Schema::dropIfExists('zip_codes');
        Schema::dropIfExists('locations');
    }
};
