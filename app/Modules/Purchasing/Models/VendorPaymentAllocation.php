<?php

namespace App\Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    /** @return BelongsTo<VendorPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(VendorPayment::class, 'vendor_payment_id');
    }
}
