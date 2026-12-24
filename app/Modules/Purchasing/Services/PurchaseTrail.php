<?php

namespace App\Modules\Purchasing\Services;

use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Requisition;
use App\Modules\Purchasing\Models\Rfq;

/**
 * The purchasing chain a document belongs to: (requisition →) RFQ → purchase order → bill. Every page in the
 * chain shows the same trail, so a user can see where a document came from and what it became.
 */
class PurchaseTrail
{
    /**
     * @return list<array{key: string, label: string, docs: list<array{number: string, href: string}>}>
     */
    public function forRfq(Rfq $rfq): array
    {
        $order = $rfq->purchase_order_id ? PurchaseOrder::find($rfq->purchase_order_id) : null;

        return $this->build($rfq->requisition_id, $rfq, $order);
    }

    /**
     * @return list<array{key: string, label: string, docs: list<array{number: string, href: string}>}>
     */
    public function forRequisition(Requisition $requisition): array
    {
        $rfq = Rfq::where('requisition_id', $requisition->id)->latest('id')->first();
        $order = $rfq && $rfq->purchase_order_id ? PurchaseOrder::find($rfq->purchase_order_id) : PurchaseOrder::where('requisition_id', $requisition->id)->latest('id')->first();

        return $this->build($requisition->id, $rfq, $order);
    }

    /**
     * @return list<array{key: string, label: string, docs: list<array{number: string, href: string}>}>
     */
    public function forOrder(PurchaseOrder $order): array
    {
        return $this->build($order->requisition_id, Rfq::where('purchase_order_id', $order->id)->first(), $order);
    }

    /**
     * @return list<array{key: string, label: string, docs: list<array{number: string, href: string}>}>
     */
    public function forInvoice(PurchaseInvoice $invoice): array
    {
        $order = PurchaseOrder::find($invoice->purchase_order_id);

        return $order ? $this->forOrder($order) : [];
    }

    /**
     * @return list<array{key: string, label: string, docs: list<array{number: string, href: string}>}>
     */
    private function build(?int $requisitionId, ?Rfq $rfq, ?PurchaseOrder $order): array
    {
        $steps = [];
        $pr = $requisitionId ? Requisition::find($requisitionId) : null;
        if ($pr) {
            // A requisition is an optional start, so it only shows when there is one.
            $steps[] = ['key' => 'requisition', 'label' => 'Requisition', 'docs' => [['number' => $pr->number, 'href' => "/purchasing/requisitions/{$pr->id}"]]];
        }
        $steps[] = ['key' => 'rfq', 'label' => 'RFQ', 'docs' => $rfq ? [['number' => $rfq->number, 'href' => "/purchasing/rfqs/{$rfq->id}"]] : []];
        $steps[] = ['key' => 'order', 'label' => 'Purchase order', 'docs' => $order ? [['number' => $order->number, 'href' => "/purchasing/orders/{$order->id}"]] : []];
        $bills = [];
        if ($order) {
            foreach (PurchaseInvoice::where('purchase_order_id', $order->id)->orderBy('id')->get(['id', 'vendor_invoice_no']) as $b) {
                $bills[] = ['number' => $b->vendor_invoice_no, 'href' => "/purchasing/invoices/{$b->id}"];
            }
        }
        $steps[] = ['key' => 'bill', 'label' => 'Bill', 'docs' => $bills];

        return $steps;
    }
}
