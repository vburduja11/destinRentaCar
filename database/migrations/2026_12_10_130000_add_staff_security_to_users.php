<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Notion I3/I8: staff accounts are deactivated, never deleted; authenticator-app MFA with recovery codes (both encrypted). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 40)->nullable()->after('email');
            $table->boolean('is_active')->default(true)->after('password');
            $table->dateTime('last_login_at')->nullable()->after('is_active');
            $table->text('app_authentication_secret')->nullable()->after('last_login_at');
            $table->text('app_authentication_recovery_codes')->nullable()->after('app_authentication_secret');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'is_active', 'last_login_at', 'app_authentication_secret', 'app_authentication_recovery_codes']);
        });
    }
};
