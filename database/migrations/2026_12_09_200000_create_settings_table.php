<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Business details, the 27 client policies and system switches (Notion I3).
| Labels and questions live in App\Domain\Settings\PolicyCatalog; this table
| keeps the values, their status and who approved them.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 32)->index();
            $table->string('key', 100)->unique();
            $table->unsignedTinyInteger('policy_number')->nullable()->index();
            $table->string('label');
            $table->text('help')->nullable();
            $table->string('type', 20);
            $table->json('value')->nullable();
            $table->string('status', 32)->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
