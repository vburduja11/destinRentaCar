<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Rental agreements (spec §5.14, Figma A08 / A08b / booking step 7). Signed copies are never edited: void and reissue. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreement_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version')->unique();
            $table->longText('body');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('agreements', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32);
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agreement_template_id')->constrained()->restrictOnDelete();
            $table->string('status', 16)->index();
            $table->longText('terms_html');
            $table->json('initials')->nullable();
            $table->json('renter_signature')->nullable();
            $table->timestamp('renter_signed_at')->nullable();
            $table->timestamp('esign_consent_at')->nullable();
            $table->foreignId('clerk_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('clerk_signature')->nullable();
            $table->timestamp('clerk_signed_at')->nullable();
            $table->string('signed_via', 16)->nullable();
            $table->string('signer_ip', 45)->nullable();
            $table->string('signer_agent', 255)->nullable();
            $table->char('content_hash', 64)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->timestamps();
            $table->unique(['number', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agreements');
        Schema::dropIfExists('agreement_templates');
    }
};
