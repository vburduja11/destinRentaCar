<?php

namespace App\Filament\Support;

use App\Filament\Pages\Agreements;
use App\Filament\Pages\DriverApproval;
use App\Filament\Pages\InspectionsList;
use App\Filament\Pages\PaymentsDeposits;
use App\Filament\Pages\Reservations;

/** The "Needs you" queues (Figma A01), shared by the dashboard and the top bar bell. Counts come from TodayBoard::needs(). */
final class NeedsQueues
{
    /** @return list<array{key: string, label: string, icon: string, tone: string, url: string}> */
    public static function all(): array
    {
        return [
            ['key' => 'licenses', 'label' => 'Licenses to review', 'icon' => 'drc-driver-approval', 'tone' => 'bg-warning-bg text-warning', 'url' => DriverApproval::getUrl()],
            ['key' => 'awaiting_payment', 'label' => 'Awaiting payment', 'icon' => 'drc-payments', 'tone' => 'bg-error-bg text-error', 'url' => Reservations::getUrl(['tab' => 'all', 'unpaid' => 1])],
            ['key' => 'change_requests', 'label' => 'Change requests', 'icon' => 'drc-calendar', 'tone' => 'bg-info-bg text-info', 'url' => Reservations::getUrl(['tab' => 'attention'])],
            ['key' => 'deposits_expiring', 'label' => 'Deposits expiring in 48 h', 'icon' => 'drc-lock', 'tone' => 'bg-warning-bg text-warning', 'url' => PaymentsDeposits::getUrl(['tab' => 'deposits'])],
            ['key' => 'failed_payments', 'label' => 'Failed payments', 'icon' => 'drc-alert', 'tone' => 'bg-error-bg text-error', 'url' => PaymentsDeposits::getUrl(['tab' => 'failed'])],
            ['key' => 'unsigned', 'label' => 'Unsigned agreements', 'icon' => 'drc-agreements', 'tone' => 'bg-info-bg text-info', 'url' => Agreements::getUrl()],
            ['key' => 'overdue', 'label' => 'Overdue returns', 'icon' => 'drc-clock', 'tone' => 'bg-subtle text-ink-secondary', 'url' => Reservations::getUrl(['tab' => 'returns'])],
            ['key' => 'inspections', 'label' => 'Inspections to finish', 'icon' => 'drc-inspections', 'tone' => 'bg-info-bg text-info', 'url' => InspectionsList::getUrl()],
        ];
    }
}
