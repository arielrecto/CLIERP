<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Models\Company;
use App\Modules\Products\Models\Product;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\OrderService;

trait MakesPurchases
{
    protected function makeVendor(Company $company, string $name = 'NutriRice Mills', array $attributes = []): Contact
    {
        return Contact::withoutGlobalScopes()->create($attributes + ['company_id' => $company->id, 'name' => $name, 'kind' => 'company', 'is_vendor' => true, 'is_active' => true]);
    }

    /** An approved order for 10 sacks at 1,000 + 12% VAT = 11,200. */
    protected function approvedOrder(Company $company, User $user, Product $product, ?Contact $vendor = null, string $qty = '10', string $price = '1000'): PurchaseOrder
    {
        $po = app(OrderService::class)->create($company, $user, [
            'vendor_id' => ($vendor ?? $this->makeVendor($company))->id, 'order_date' => '2026-03-10',
            'lines' => [['product_id' => $product->id, 'quantity' => $qty, 'unit_price' => $price, 'tax_rate' => 12]],
        ]);
        $po->update(['status' => PurchaseOrder::APPROVED]);

        return $po->fresh();
    }
}
