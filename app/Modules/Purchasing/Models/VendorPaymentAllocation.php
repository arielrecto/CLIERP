<?php

namespace App\Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $vendor_payment_id
 * @property int $purchase_invoice_id
 * @property numeric-string $amount
 */
class VendorPaymentAllocation extends Model
{
    protected $fillable = ['vendor_payment_id', 'purchase_invoice_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
