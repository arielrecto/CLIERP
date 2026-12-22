<?php

namespace App\Modules\Tax\Services;

use App\Modules\Accounting\Services\LedgerReport;
use App\Modules\Foundation\Contracts\TaxableTransactions;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Support\TaxableEntry;
use Carbon\CarbonImmutable;

/** VAT lists, the VAT return summary, Form 2307 certificates, and the check against the general ledger. */
class TaxReports
{
    public const OUTPUT_VAT = '21350';

    public const INPUT_VAT = '12110';

    public function __construct(private TaxableTransactions $source, private LedgerReport $ledger) {}

    /**
     * The summary list of sales or purchases for a period (SLSP).
     *
     * @return array{rows: list<array{date: string, document: string, number: string, party: string, tin: string|null, base: string, vat: string, total: string}>, base: numeric-string, vat: numeric-string, total: numeric-string}
     */
    public function list(Company $company, string $side, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = [];
        $base = $vat = '0.00';
        foreach ($this->entries($company, $side, $from, $to) as $e) {
            $rows[] = ['date' => $e->date->toDateString(), 'document' => $e->document, 'number' => $e->number, 'party' => $e->party, 'tin' => $e->tin, 'base' => $e->base, 'vat' => $e->vat, 'total' => bcadd($e->base, $e->vat, 2)];
            $base = bcadd($base, $e->base, 2);
            $vat = bcadd($vat, $e->vat, 2);
        }

        return ['rows' => $rows, 'base' => $base, 'vat' => $vat, 'total' => bcadd($base, $vat, 2)];
    }

    /**
     * Output VAT less input VAT, set against what the ledger booked in the same period. They must agree before filing.
     *
     * @return array{sales: numeric-string, output_vat: numeric-string, purchases: numeric-string, input_vat: numeric-string, payable: numeric-string, gl_output: numeric-string, gl_input: numeric-string, output_difference: numeric-string, input_difference: numeric-string, agrees: bool}
     */
    public function vatReturn(Company $company, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sales = $this->list($company, TaxableEntry::SALES, $from, $to);
        $purchases = $this->list($company, TaxableEntry::PURCHASES, $from, $to);
        $before = $from->subDay();
        // Output tax is a credit-normal account and input tax a debit-normal one, so each balance is its own natural side.
        $glOutput = bcsub($this->ledger->balance($company, self::OUTPUT_VAT, $to), $this->ledger->balance($company, self::OUTPUT_VAT, $before), 2);
        $glInput = bcsub($this->ledger->balance($company, self::INPUT_VAT, $to), $this->ledger->balance($company, self::INPUT_VAT, $before), 2);
        $outDiff = bcsub($sales['vat'], $glOutput, 2);
        $inDiff = bcsub($purchases['vat'], $glInput, 2);

        return [
            'sales' => $sales['base'], 'output_vat' => $sales['vat'], 'purchases' => $purchases['base'], 'input_vat' => $purchases['vat'],
            'payable' => bcsub($sales['vat'], $purchases['vat'], 2), 'gl_output' => $glOutput, 'gl_input' => $glInput,
            'output_difference' => $outDiff, 'input_difference' => $inDiff, 'agrees' => bccomp($outDiff, '0', 2) === 0 && bccomp($inDiff, '0', 2) === 0,
        ];
    }

    /**
     * What was withheld from each vendor by ATC, ready for a Form 2307 certificate.
     *
     * @return list<array{vendor: string, tin: string|null, atc: string, base: numeric-string, withheld: numeric-string, invoices: int}>
     */
    public function certificates(Company $company, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $groups = [];
        foreach ($this->entries($company, TaxableEntry::PURCHASES, $from, $to) as $e) {
            if ($e->atc === null || bccomp($e->withheld, '0', 2) <= 0) {
                continue;
            }
            $key = $e->party.'|'.$e->atc;
            $g = $groups[$key] ?? ['vendor' => $e->party, 'tin' => $e->tin, 'atc' => $e->atc, 'base' => '0.00', 'withheld' => '0.00', 'invoices' => 0];
            $g['base'] = bcadd($g['base'], $e->base, 2);
            $g['withheld'] = bcadd($g['withheld'], $e->withheld, 2);
            $g['invoices']++;
            $groups[$key] = $g;
        }
        ksort($groups);

        return array_values($groups);
    }

    /** @return list<TaxableEntry> */
    private function entries(Company $company, string $side, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(array_filter($this->source->between($company, $from, $to), fn (TaxableEntry $e): bool => $e->side === $side));
    }
}
