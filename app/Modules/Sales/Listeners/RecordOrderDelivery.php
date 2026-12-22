<?php

namespace App\Modules\Sales\Listeners;

use App\Modules\Foundation\Events\GoodsDelivered;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\OrderService;

/** When stock leaves for a sales order, the order records how much of it has been delivered. */
class RecordOrderDelivery
{
    public function __construct(private OrderService $orders) {}

    public function handle(GoodsDelivered $event): void
    {
        if ($event->sourceType !== OrderService::SOURCE || $event->sourceId === null) {
            return;
        }
        $order = SalesOrder::withoutGlobalScopes()->where('company_id', $event->companyId)->find($event->sourceId);
        if ($order) {
            $this->orders->recordDelivered($order, $event->productId, $event->quantity);
        }
    }
}
