<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fleet (Notion I2). Rates per car from the Destin hub; undecided values stay null. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_classes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('make')->nullable();         // maker logo in front of the name (hub, Dec 9)
            $table->string('category');                 // Figma fleet chips: sedan, suv, ...
            $table->boolean('or_similar')->default(true);
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('seats')->nullable();
            $table->unsignedTinyInteger('bags')->nullable();
            $table->unsignedTinyInteger('doors')->nullable();
            $table->string('fuel_type', 20)->nullable(); // Gas, Electric (as on destinrentacar.com)
            $table->unsignedBigInteger('daily_rate_cents')->nullable();
            $table->unsignedBigInteger('weekly_rate_cents')->nullable(); // null = 7 × daily
            $table->unsignedBigInteger('deposit_cents')->nullable();     // null = rule 4 default
            $table->unsignedTinyInteger('min_driver_age')->nullable();   // null = rule 1
            $table->string('image_path')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('shown_online')->default(true);
            $table->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_class_id')->constrained()->restrictOnDelete();
            $table->string('unit_number')->unique();
            $table->char('vin', 17)->nullable()->unique();
            $table->string('plate')->nullable();
            $table->string('plate_state', 2)->default('FL');
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('make')->nullable();
            $table->string('model')->nullable();
            $table->string('trim')->nullable();
            $table->string('color')->nullable();
            $table->string('body_type')->nullable();
            $table->unsignedTinyInteger('seats')->nullable();
            $table->unsignedInteger('max_payload_lbs')->nullable();
            $table->decimal('tank_gallons', 5, 1)->nullable();
            $table->string('fuel_type')->nullable();
            $table->unsignedInteger('odometer')->nullable();
            $table->string('status')->default('available');
            $table->unsignedBigInteger('daily_rate_override_cents')->nullable();
            $table->date('acquired_on')->nullable();
            $table->unsignedBigInteger('acquisition_cost_cents')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['vehicle_class_id', 'status']);
            $table->index('status');
        });

        Schema::create('vehicle_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('alt')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('vehicle_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->unsignedBigInteger('amount_cents');
            $table->date('incurred_on');
            $table->string('vendor')->nullable();
            $table->unsignedInteger('odometer')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['vehicle_id', 'incurred_on']);
        });

        Schema::create('vehicle_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('reason');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['vehicle_id', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_blocks');
        Schema::dropIfExists('vehicle_costs');
        Schema::dropIfExists('vehicle_photos');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('vehicle_classes');
    }
};
