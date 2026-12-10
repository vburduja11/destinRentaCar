<?php

namespace App\Console\Commands;

use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingStatus;
use App\Enums\StaffRole;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * Not for production: the owner approved every value for the demo (Dec 10). Approves each of the 27 rules
 * through the real Owner action, then every other filled-in setting. An empty setting stays
 * "Not configured": nothing is invented.
 */
class ApproveAllForDemo extends Command
{
    protected $signature = 'demo:approve-all';

    protected $description = 'Mark every filled-in setting approved by the Owner (not in production)';

    public function handle(ApproveRule $approve, Policy $policy): int
    {
        if (app()->environment('production')) {
            $this->error('Not in production: the Owner approves each rule in Business rules.');

            return self::FAILURE;
        }

        $owner = User::role(StaffRole::Owner->value)->orderBy('id')->first();
        if ($owner === null) {
            $this->error('No Owner account. Run the seeders first.');

            return self::FAILURE;
        }

        foreach (PolicyCatalog::rules() as $rule) {
            if ($policy->ruleStatus($rule->number) === SettingStatus::Approved) {
                continue;
            }
            try {
                $approve->handle($owner, $rule->number);
            } catch (ValidationException $e) {
                $this->warn("Rule {$rule->number} not approved: ".implode(' ', $e->validator->errors()->all()));
            }
        }

        app(CauserResolver::class)->setCauser($owner);
        DB::transaction(fn () => Setting::query()
            ->whereNotNull('value')
            ->where(fn ($q) => $q->where('status', '!=', SettingStatus::Approved->value)->orWhereNull('approved_by'))
            ->lockForUpdate()
            ->get()
            ->each(fn (Setting $row) => $row->fill([
                'status' => SettingStatus::Approved,
                'approved_by' => $owner->id,
                'approved_at' => now(),
            ])->save()));

        $policy->flush();
        $this->info($policy->approvedRuleCount().' of '.count(PolicyCatalog::rules()).' rules approved by '.$owner->name.'.');

        return self::SUCCESS;
    }
}
