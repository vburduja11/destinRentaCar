<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 6: Stripe payments (Notion I6). Money is integer cents. Card data never touches our server:
 * only Stripe IDs, brand, last 4, expiry and funding type are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();                 // lower-cased
            $table->string('phone')->nullable();
            $table->string('stripe_customer_id')->nullable()->unique();
            $table->timestamps();
        });

        // Named counters, e.g. booking numbers. Read and bumped under a row lock.
        Schema::create('sequences', function (Blueprint $table) {
            $table->string('name')->primary();
            $table->unsignedBigInteger('next');
            $table->timestamps();
        });

        Schema::table('reservation_holds', function (Blueprint $table) {
            $table->string('booking_number')->nullable()->unique()->after('token');
            $table->foreignId('customer_id')->nullable()->after('booking_number')->constrained()->nullOnDelete();
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('source')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_hold_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('reservation_hold_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('purpose');                         // booking, balance, deposit, extra_charge
            $table->string('method')->default('card');         // card, cash
            $table->string('status');                          // pending, succeeded, failed, canceled
            $table->unsignedBigInteger('amount_cents');
            $table->string('idempotency_key')->nullable()->unique();
            $table->string('stripe_payment_intent_id')->nullable()->unique();
            $table->string('stripe_payment_method_id')->nullable();
            $table->string('card_brand')->nullable();
            $table->char('card_last4', 4)->nullable();
            $table->unsignedTinyInteger('card_exp_month')->nullable();
            $table->unsignedSmallInteger('card_exp_year')->nullable();
            $table->string('card_funding')->nullable();         // credit, debit, prepaid, unknown
            $table->string('failure_code')->nullable();
            $table->boolean('needs_refund')->default(false);   // paid, but the car could not be kept
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stripe_events', function (Blueprint $table) {
            $table->id();
            $table->string('stripe_id')->unique();
            $table->string('type')->index();
            $table->string('object_id')->nullable()->index();
            $table->json('payload');
            $table->dateTime('processed_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_events');
        Schema::dropIfExists('payments');
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reservation_hold_id');
            $table->dropConstrainedForeignId('customer_id');
        });
        Schema::table('reservation_holds', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
            $table->dropUnique(['booking_number']);
            $table->dropColumn('booking_number');
        });
        Schema::dropIfExists('sequences');
        Schema::dropIfExists('customers');
    }
};
