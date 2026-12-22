<?php

namespace App\Modules\Sales\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;

/** Who owes what, by how late: not yet due, 1–30, 31–60, 61–90 and over 90 days past due. */
class AgingReport
{
    public const BUCKETS = ['current', 'd1_30', 'd31_60', 'd61_90', 'over_90'];

    /**
     * @return array{totals: array<string, numeric-string>, rows: list<array{contact_id: int, customer: string, buckets: array<string, numeric-string>, total: numeric-string}>}
     */
    public function forCompany(Company $company, CarbonImmutable $asOf): array
    {
        $zero = array_fill_keys(self::BUCKETS, '0.00');
        $totals = $zero;
        $byCustomer = [];
        $invoices = SalesInvoice::withoutGlobalScopes()->with('customer:id,name')->where(['company_id' => $company->id, 'status' => SalesInvoice::POSTED])->orderBy('due_date')->get();
        foreach ($invoices as $inv) {
            $balance = $inv->balance();
            if (bccomp($balance, '0', 2) <= 0) {
                continue;
            }
            $late = (int) $inv->due_date->diffInDays($asOf, false);
            $bucket = $late <= 0 ? 'current' : ($late <= 30 ? 'd1_30' : ($late <= 60 ? 'd31_60' : ($late <= 90 ? 'd61_90' : 'over_90')));
            $row = $byCustomer[$inv->contact_id] ?? ['contact_id' => $inv->contact_id, 'customer' => $inv->customer->name ?? '', 'buckets' => $zero, 'total' => '0.00'];
            $row['buckets'][$bucket] = bcadd($row['buckets'][$bucket], $balance, 2);
            $row['total'] = bcadd($row['total'], $balance, 2);
            $byCustomer[$inv->contact_id] = $row;
            $totals[$bucket] = bcadd($totals[$bucket], $balance, 2);
        }
        $rows = array_values($byCustomer);
        usort($rows, fn (array $a, array $b) => bccomp($b['total'], $a['total'], 2));

        return ['totals' => $totals, 'rows' => $rows];
    }
}
