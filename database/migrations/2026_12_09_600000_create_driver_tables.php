<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Phase 7: drivers, license and insurance photos, and the log of who looked at them (Notion I2/I3, spec §11). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('dob');                                   // encrypted
            $table->text('address')->nullable();                   // encrypted
            $table->text('license_number');                        // encrypted
            $table->string('license_hash', 64)->index();           // HMAC for lookups
            $table->string('license_state');
            $table->date('license_issued')->nullable();
            $table->date('license_expires');
            $table->string('insurer')->nullable();
            $table->text('policy_number')->nullable();             // encrypted
            $table->string('status')->index();
            $table->json('checklist')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('license_images', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->string('kind');                                // license | insurance
            $table->string('path');
            $table->unsignedInteger('size');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->timestamps();
        });

        Schema::create('license_image_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_image_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('ip', 45)->nullable();
            $table->dateTime('viewed_at');
        });

        Schema::create('reservation_drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->constrained()->cascadeOnDelete();
            $table->string('role');                                // main | additional
            $table->timestamps();
            $table->unique(['reservation_id', 'driver_id']);
        });

        Schema::table('reservation_holds', function (Blueprint $table) {
            $table->foreignId('driver_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reservation_holds', fn (Blueprint $table) => $table->dropConstrainedForeignId('driver_id'));
        Schema::dropIfExists('reservation_drivers');
        Schema::dropIfExists('license_image_views');
        Schema::dropIfExists('license_images');
        Schema::dropIfExists('drivers');
    }
};
