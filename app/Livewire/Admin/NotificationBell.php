<?php

namespace App\Livewire\Admin;

use App\Domain\Fleet\VehicleStatus;
use App\Domain\Reservations\TodayBoard;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Filament\Support\NeedsQueues;
use App\Models\Vehicle;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Top bar bell: what needs staff right now, each line one click from its list. Refreshes every minute. */
class NotificationBell extends Component
{
    /** @return list<array{label: string, icon: string, tone: string, url: string, count: int}> */
    public function items(): array
    {
        $needs = app(TodayBoard::class)->needs();
        $items = [];
        foreach (NeedsQueues::all() as $q) {
            if (($needs[$q['key']] ?? 0) > 0) {
                $items[] = ['label' => $q['label'], 'icon' => $q['icon'], 'tone' => $q['tone'], 'url' => $q['url'], 'count' => $needs[$q['key']]];
            }
        }
        $cleaning = Vehicle::query()->where('status', VehicleStatus::Cleaning)->count();
        if ($cleaning > 0) {
            $items[] = ['label' => 'Cars to mark ready', 'icon' => 'drc-fleet', 'tone' => 'bg-brand-soft text-gulf-deep',
                'url' => VehicleResource::getUrl('index', ['status' => 'cleaning']), 'count' => $cleaning];
        }

        return $items;
    }

    public function render(): View
    {
        $items = $this->items();

        return view('livewire.admin.notification-bell', ['items' => $items, 'total' => array_sum(array_column($items, 'count'))]);
    }
}
