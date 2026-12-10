<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every email we send (spec §6, A05 "Emails sent" with a stored HTML preview). Kept a year (§11). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->nullable()->constrained();
            $table->string('kind', 8);                       // EmailKind: c01…c14, s01…s06
            $table->string('to');
            $table->string('subject');
            $table->longText('html');
            $table->json('attachments')->nullable();         // file names
            $table->string('dedupe_key')->nullable()->unique();
            $table->string('status', 12)->default('sent');   // sent | failed
            $table->string('error')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['reservation_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
    }
};
