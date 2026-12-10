<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Inspections (spec Admin §7, Figma A07/A07b) and the reservation lines that return charges go to. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 8);
            $table->string('status', 16)->index();
            $table->unsignedTinyInteger('step')->default(1);
            $table->unsignedInteger('odometer')->nullable();
            $table->unsignedTinyInteger('fuel')->nullable();
            $table->json('checks')->nullable();
            $table->string('check_note', 500)->nullable();
            $table->json('conditions')->nullable();
            $table->string('cleanliness', 8)->nullable();
            $table->json('renter_signature')->nullable();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['reservation_id', 'kind']);
        });

        Schema::create('inspection_damages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('side', 8);
            $table->decimal('x', 5, 2);
            $table->decimal('y', 5, 2);
            $table->string('kind', 16);
            $table->string('part', 80)->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('cost_cents')->nullable();
            $table->foreignId('carried_from_id')->nullable()->constrained('inspection_damages')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('inspection_photos', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inspection_damage_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('path');
            $table->unsignedInteger('size');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->timestamps();
        });

        Schema::create('reservation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 24);
            $table->string('stage', 16);
            $table->string('label');
            $table->unsignedInteger('quantity')->default(1);
            $table->bigInteger('amount_cents');
            $table->foreignId('inspection_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_key', 40)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['inspection_id', 'source_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_lines');
        Schema::dropIfExists('inspection_photos');
        Schema::dropIfExists('inspection_damages');
        Schema::dropIfExists('inspections');
    }
};
