<?php

namespace App\Modules\Purchasing\Services;

use App\Modules\Foundation\Contracts\IncomingGoods;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;

/** Open purchase order lines, as the incoming side of Inventory sees them. */
class ExpectedReceipts implements IncomingGoods
{
    public function __construct(private CompanyModules $modules) {}

    public function expected(Company $company): array
    {
        if (! $this->modules->isEnabled($company, 'purchasing')) {
            return [];
        }

        $orders = PurchaseOrder::withoutGlobalScopes()->with(['vendor:id,name', 'lines'])
            ->where('company_id', $company->id)->whereIn('status', [PurchaseOrder::APPROVED, PurchaseOrder::PARTIALLY_RECEIVED])
            ->orderByRaw('expected_date is null')->orderBy('expected_date')->orderBy('id')->get();

        $out = [];
        foreach ($orders as $order) {
            foreach ($order->lines as $line) {
                $left = $this->left($line);
                if (bccomp($left, '0', 4) > 0) {
                    $out[] = ['product_id' => $line->product_id, 'quantity' => $left, 'reference' => $order->number, 'party' => $order->vendor?->name, 'expected' => $order->expected_date?->toDateString(), 'href' => "/purchasing/orders/{$order->id}"];
                }
            }
        }

        return $out;
    }

    /** @return numeric-string */
    private function left(PurchaseOrderLine $line): string
    {
        $ordered = DocumentMath::decimal($line->quantity, 4);
        $received = bcmul(DocumentMath::decimal($line->accepted_quantity, 4), DocumentMath::decimal($line->factor, 4), 4);

        return bcsub(bcmul($ordered, DocumentMath::decimal($line->factor, 4), 4), $received, 4);
    }
}
