<?php

namespace App\Livewire\Concerns;

use App\Domain\Payments\GatewayError;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Stripe trouble never ends in an error page: staff see a red notification, renters a message on the
 * form ($gatewayErrorField). Nothing was saved: the work runs in a transaction that rolls back.
 */
trait ShowsGatewayErrors
{
    public function exception(\Throwable $e, callable $stopPropagation): void
    {
        if (! $e instanceof GatewayError) {
            return;
        }
        if ($this instanceof Page) {
            Notification::make()->danger()->title('Stripe did not do that')->body($e->getMessage())->persistent()->send();
            $this->dispatch('close-modal', id: 'capture-deposit');
            $this->dispatch('close-modal', id: 'refund-payment');
        } else {
            $this->addError(property_exists($this, 'gatewayErrorField') ? $this->gatewayErrorField : 'change', $e->getMessage());
        }
        $stopPropagation();
    }
}
