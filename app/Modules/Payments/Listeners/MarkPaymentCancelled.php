<?php

namespace App\Modules\Payments\Listeners;

use App\Events\OrderCancelled;
use App\Modules\Payments\Models\Payment;

/**
 * A cancelled order can no longer be paid, so its pending payments are closed.
 * The gateway's late webhook would otherwise still find a pending payment.
 */
class MarkPaymentCancelled
{
    public function handle(OrderCancelled $event): void
    {
        Payment::where('order_id', $event->order->id)
            ->where('status', Payment::PENDING)
            ->update(['status' => Payment::FAILED]);
    }
}
