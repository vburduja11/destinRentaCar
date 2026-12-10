<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 10: deposit holds (manual-capture PaymentIntents) and refunds (spec §10, Notion I6). Money in cents. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('attempt');                   // 1, 2… a renewal or a retry is a new hold
            $table->string('status');                                  // scheduled, needs_action, held, kept, partly_kept, released, failed, expired, replaced
            $table->unsignedBigInteger('amount_cents');
            $table->unsignedBigInteger('kept_cents')->default(0);      // captured from the hold
            $table->string('idempotency_key')->unique();
            $table->string('stripe_payment_intent_id')->nullable()->unique();
            $table->string('client_secret')->nullable();               // only while the renter must finish 3-D Secure on the iPad
            $table->string('stripe_payment_method_id')->nullable();
            $table->string('card_brand')->nullable();
            $table->char('card_last4', 4)->nullable();
            $table->unsignedTinyInteger('card_exp_month')->nullable();
            $table->unsignedSmallInteger('card_exp_year')->nullable();
            $table->string('card_funding')->nullable();
            $table->string('failure_code')->nullable();
            $table->dateTime('place_at')->nullable();                  // rule 5: when a scheduled hold is placed
            $table->dateTime('expires_at')->nullable();                // Stripe's capture_before, never assumed
            $table->dateTime('release_at')->nullable();                // rule 7: after the return inspection
            $table->foreignId('placed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('placed_at')->nullable();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('settled_at')->nullable();
            $table->string('settle_reason')->nullable();
            $table->foreignId('replaced_by_id')->nullable()->constrained('deposits')->nullOnDelete();
            $table->dateTime('expiry_alerted_at')->nullable();
            $table->timestamps();
            $table->unique(['reservation_id', 'attempt']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->nullable()->constrained()->restrictOnDelete(); // null: paid after the hold ran out, never booked
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->string('reason');
            $table->string('status');                                  // pending, succeeded, failed, canceled
            $table->string('idempotency_key')->unique();
            $table->string('stripe_refund_id')->nullable()->unique();
            $table->string('failure_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('refunded_at')->nullable();
            $table->timestamps();
        });

        // An airport drop-off is self-service: nobody is there to sign the return (Notion, Dec 9).
        Schema::table('inspections', function (Blueprint $table) {
            $table->boolean('renter_absent')->default(false)->after('renter_signature');
        });
    }

    public function down(): void
    {
        Schema::table('inspections', fn (Blueprint $table) => $table->dropColumn('renter_absent'));
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('deposits');
    }
};
