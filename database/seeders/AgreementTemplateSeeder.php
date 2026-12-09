<?php

namespace Database\Seeders;

use App\Models\AgreementTemplate;
use Illuminate\Database\Seeder;

/**
 * Version 1 of the rental terms: the Florida draft adapted from the paper form (Notion hub, "Florida rental
 * terms (draft)"). It stays unapproved until the owner approves it; a Florida attorney review is still open.
 */
class AgreementTemplateSeeder extends Seeder
{
    public function run(): void
    {
        if (AgreementTemplate::query()->exists()) {
            return;
        }

        AgreementTemplate::create([
            'version' => 1,
            'body' => (string) file_get_contents(database_path('data/agreement-terms-v1.md')),
        ]);
    }
}
