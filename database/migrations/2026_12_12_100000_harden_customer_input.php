<?php

use App\Domain\Input\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * fix/input-validation: the name on the license and on the insurance policy (checked against the driver, flagged for
 * staff when different), review flags, the photo hash (no duplicate sides), and every stored phone moved to E.164.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $t) {
            $t->string('license_name', 120)->nullable()->after('license_state');
            $t->string('insured_name', 120)->nullable()->after('insurer');
            $t->json('review_flags')->nullable()->after('review_reason');
            // Home address split (owner, Dec 10): "address" stays the street line; city and ZIP encrypted like it.
            $t->text('address_city')->nullable()->after('address');
            $t->string('address_state', 60)->nullable()->after('address_city');
            $t->text('address_zip')->nullable()->after('address_state');
        });
        Schema::table('license_images', function (Blueprint $t) {
            $t->char('content_hash', 64)->nullable()->after('height');
        });
        Schema::table('reservations', function (Blueprint $t) {
            $t->json('review_flags')->nullable();
        });

        // Phones to E.164; anything that does not parse stays as typed and is logged for staff to fix.
        $unparsed = [];
        foreach (['customers', 'drivers', 'users'] as $table) {
            DB::table($table)->whereNotNull('phone')->where('phone', '!=', '')->orderBy('id')->select(['id', 'phone'])
                ->chunkById(500, function ($rows) use ($table, &$unparsed) {
                    foreach ($rows as $row) {
                        $e164 = Phone::toE164($row->phone);
                        if ($e164 === null) {
                            $unparsed[] = ['table' => $table, 'id' => $row->id];
                        } elseif ($e164 !== $row->phone) {
                            DB::table($table)->where('id', $row->id)->update(['phone' => $e164]);
                        }
                    }
                });
        }
        if ($unparsed !== []) {
            // Never the number itself in a log (personal data): which record to open and fix.
            Log::warning('Phone numbers that could not be converted to E.164', ['records' => $unparsed]);
            if (Schema::hasTable('activity_log')) {
                DB::table('activity_log')->insert([
                    'log_name' => 'data-migration',
                    'description' => count($unparsed).' phone '.(count($unparsed) === 1 ? 'number' : 'numbers').' could not be converted to E.164; open each record and fix it',
                    'properties' => json_encode(['records' => $unparsed]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('drivers', fn (Blueprint $t) => $t->dropColumn(['license_name', 'insured_name', 'review_flags', 'address_city', 'address_state', 'address_zip']));
        Schema::table('license_images', fn (Blueprint $t) => $t->dropColumn('content_hash'));
        Schema::table('reservations', fn (Blueprint $t) => $t->dropColumn('review_flags'));
    }
};
