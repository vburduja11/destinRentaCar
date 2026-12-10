<?php

namespace App\Domain\Manage;

enum ChangeStatus: string
{
    case PendingPayment = 'pending_payment';
    case Requested = 'requested';
    case Applied = 'applied';
    case Failed = 'failed';
    case Canceled = 'canceled';
}
