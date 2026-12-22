<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\CommissionPlan;

/** The commission formulas, in exact decimals. A month's commission is never negative. */
class CommissionPlans
{
    /**
     * @param  numeric-string  $netSales  invoices less credit notes, VAT excluded
     * @param  numeric-string  $units  sales units sold, net of returns
     * @param  numeric-string  $target  the salesperson's monthly target
     * @return numeric-string
     */
    public function amount(CommissionPlan $plan, string $netSales, string $units, string $target): string
    {
        $rate = bcdiv(SalesMath::decimal($plan->rate), '100', 8);
        $amount = match ($plan->kind) {
            'tiered' => $this->tiered($plan, $netSales, $target, $rate),
            'bonus' => bcadd(bcmul($netSales, $rate, 8), bccomp($target, '0', 2) > 0 && bccomp($netSales, $target, 2) >= 0 ? SalesMath::decimal($plan->bonus ?? 0, 2) : '0', 8),
            'per_unit' => bcmul($units, SalesMath::decimal($plan->per_unit ?? 0, 2), 8),
            default => bcmul($netSales, $rate, 8),
        };

        return bccomp($amount, '0', 8) <= 0 ? '0.00' : SalesMath::round($amount);
    }

    /**
     * @param  numeric-string  $netSales
     * @param  numeric-string  $target
     * @param  numeric-string  $rate
     * @return numeric-string
     */
    private function tiered(CommissionPlan $plan, string $netSales, string $target, string $rate): string
    {
        if (bccomp($target, '0', 2) <= 0 || bccomp($netSales, $target, 2) <= 0 || $plan->over_target_rate === null) {
            return bcmul($netSales, $rate, 8);
        }
        $over = bcdiv(SalesMath::decimal($plan->over_target_rate), '100', 8);

        return bcadd(bcmul($target, $rate, 8), bcmul(bcsub($netSales, $target, 2), $over, 8), 8);
    }
}
