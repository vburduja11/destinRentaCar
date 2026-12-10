<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Issued PDFs (spec §6, Documents library A15): every version kept, the newest shown first. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained();
            $table->string('kind', 32);                 // DocumentKind
            $table->string('number', 40);               // RA-10458, INV-10458-1, RF-10458-1 …
            $table->unsignedInteger('version')->default(1);
            $table->nullableMorphs('source');           // the refund, deposit, inspection or agreement it is about
            $table->string('path');
            $table->unsignedInteger('size');
            $table->char('sha256', 64);
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['reservation_id', 'kind']);
            $table->unique(['kind', 'number', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
