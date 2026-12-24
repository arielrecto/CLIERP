<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;

/**
 * The selling chain a document belongs to: quotation → sales order → invoice. Every page in the chain shows the
 * same trail, top right beside the breadcrumb, so a user sees where a document came from and what it became.
 */
class SalesTrail
{
    /**
     * @return list<array{key: string, label: string, docs: list<array{number: string, href: string}>}>
     */
    public function forQuotation(Quotation $quotation): array
    {
        return $this->build($quotation, SalesOrder::where('quotation_id', $quotation->id)->latest('id')->first());
    }

    /**
     * @return list<array{key: string, label: string, docs: list<array{number: string, href: string}>}>
     */
    public function forOrder(SalesOrder $order): array
    {
        return $this->build($order->quotation_id ? Quotation::find($order->quotation_id) : null, $order);
    }

    /**
     * @return list<array{key: string, label: string, docs: list<array{number: string, href: string}>}>
     */
    public function forInvoice(SalesInvoice $invoice): array
    {
        $order = $invoice->sales_order_id ? SalesOrder::find($invoice->sales_order_id) : null;

        return $order ? $this->forOrder($order) : [];
    }

    /**
     * @return list<array{key: string, label: string, docs: list<array{number: string, href: string}>}>
     */
    private function build(?Quotation $quotation, ?SalesOrder $order): array
    {
        $invoices = [];
        if ($order) {
            foreach (SalesInvoice::where('sales_order_id', $order->id)->orderBy('id')->get(['id', 'number']) as $i) {
                $invoices[] = ['number' => $i->number, 'href' => "/sales/invoices/{$i->id}"];
            }
        }

        return [
            ['key' => 'quotation', 'label' => 'Quotation', 'docs' => $quotation ? [['number' => $quotation->number, 'href' => "/sales/quotations/{$quotation->id}"]] : []],
            ['key' => 'order', 'label' => 'Sales order', 'docs' => $order ? [['number' => $order->number, 'href' => "/sales/orders/{$order->id}"]] : []],
            ['key' => 'invoice', 'label' => 'Invoice', 'docs' => $invoices],
        ];
    }
}
