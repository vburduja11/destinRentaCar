<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** QA BUG-06: a separate card for the deposit hold, saved by a Stripe SetupIntent. Stripe IDs and card summary only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->string('deposit_setup_intent_id')->nullable()->unique();
            $table->string('deposit_payment_method_id')->nullable();
            $table->string('deposit_card_brand')->nullable();
            $table->char('deposit_card_last4', 4)->nullable();
            $table->unsignedTinyInteger('deposit_card_exp_month')->nullable();
            $table->unsignedSmallInteger('deposit_card_exp_year')->nullable();
            $table->string('deposit_card_funding')->nullable();
            $table->unsignedSmallInteger('deposit_card_attempts')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropUnique(['deposit_setup_intent_id']);
            $table->dropColumn(['deposit_setup_intent_id', 'deposit_payment_method_id', 'deposit_card_brand', 'deposit_card_last4',
                'deposit_card_exp_month', 'deposit_card_exp_year', 'deposit_card_funding', 'deposit_card_attempts']);
        });
    }
};
