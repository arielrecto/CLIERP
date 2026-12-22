<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\FiscalPeriod;
use App\Modules\Foundation\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Year-end: a checklist, then the closing entry that zeroes every revenue, cost and expense account into
 * Undivided Net Surplus. Splitting the surplus into funds, interest on share capital and patronage refunds
 * follows the bylaws, so it is done afterwards by journal entry.
 */
class YearEndClose
{
    public const SOURCE = 'year_end_close';

    /** Where the year's profit or loss lands. */
    public const SURPLUS = '30400';

    public function __construct(private JournalPoster $poster, private LedgerReport $ledger, private InventoryReconciliation $inventory, private ActivityLogger $log) {}

    /**
     * @return array{items: list<array{label: string, ok: bool, detail: string}>, ready: bool, closed: bool, net: numeric-string}
     */
    public function checklist(Company $company, int $year): array
    {
        $end = CarbonImmutable::create($year, 12, 31)->startOfDay();
        $trial = $this->ledger->trialBalance($company, $end);
        $items = [['label' => 'Debits equal credits', 'ok' => $trial['debit'] === $trial['credit'], 'detail' => 'Total debits '.number_format((float) $trial['debit'], 2).' and credits '.number_format((float) $trial['credit'], 2)]];

        $periods = FiscalPeriod::withoutGlobalScopes()->where(['company_id' => $company->id, 'year' => $year])->get();
        $december = $periods->firstWhere('number', 12);
        $items[] = ['label' => 'December still accepts the closing entry', 'ok' => $december === null || $december->status !== FiscalPeriod::LOCKED, 'detail' => $december ? "December is {$december->status}." : 'No fiscal periods are set up for this year.'];
        $early = $periods->where('number', '<', 12)->filter(fn (FiscalPeriod $p) => $p->status === FiscalPeriod::OPEN)->count();
        $items[] = ['label' => 'Months before December are closed or locked', 'ok' => $early === 0, 'detail' => $early === 0 ? 'All earlier months are closed.' : "{$early} month(s) are still open."];

        $assets = FixedAsset::withoutGlobalScopes()->where(['company_id' => $company->id, 'status' => FixedAsset::ACTIVE])->whereNotNull('life_months')->whereDate('purchase_date', '<=', $end)->count();
        if ($assets > 0) {
            $unrun = DB::table('asset_depreciations')->join('fixed_assets', 'fixed_assets.id', '=', 'asset_depreciations.fixed_asset_id')->where('fixed_assets.company_id', $company->id)->whereDate('asset_depreciations.period', '=', $end->startOfMonth()->toDateString())->count();
            $items[] = ['label' => 'Depreciation is posted through December', 'ok' => $unrun > 0, 'detail' => $unrun > 0 ? 'December depreciation is posted.' : "{$assets} active asset(s) have no December depreciation yet."];
        }
        $stock = $this->inventory->check($company, $end);
        if ($stock !== null) {
            $items[] = ['label' => 'Stock records agree with the ledger', 'ok' => (float) $stock['difference'] === 0.0, 'detail' => 'Difference '.number_format((float) $stock['difference'], 2)];
        }

        $closed = JournalEntry::withoutGlobalScopes()->where(['company_id' => $company->id, 'source' => self::SOURCE])->where('idempotency_key', $this->key($company, $year))->exists();

        return ['items' => $items, 'ready' => $items[0]['ok'] && $items[1]['ok'] && ! $closed, 'closed' => $closed, 'net' => $this->net($company, $year)];
    }

    public function close(Company $company, User $user, int $year): JournalEntry
    {
        $check = $this->checklist($company, $year);
        if ($check['closed']) {
            throw new JournalException("{$year} has already been closed.");
        }
        if (! $check['items'][0]['ok']) {
            throw new JournalException('Debits and credits do not match, so the year cannot be closed.');
        }
        $lines = [];
        $net = '0.00';
        foreach ($this->balances($company, $year) as $code => $balance) {
            // balance = credit − debit; a revenue account with 500 net credit is debited 500 to bring it to zero.
            $lines[] = bccomp($balance, '0', 2) > 0 ? ['account' => (string) $code, 'debit' => $balance, 'memo' => "Close {$year}"] : ['account' => (string) $code, 'credit' => bcmul($balance, '-1', 2), 'memo' => "Close {$year}"];
            $net = bcadd($net, $balance, 2);
        }
        if ($lines === []) {
            throw new JournalException("There is nothing to close in {$year}.");
        }
        if (bccomp($net, '0', 2) > 0) {
            $lines[] = ['account' => self::SURPLUS, 'credit' => $net, 'memo' => "Net surplus {$year}"];
        } elseif (bccomp($net, '0', 2) < 0) {
            $lines[] = ['account' => self::SURPLUS, 'debit' => bcmul($net, '-1', 2), 'memo' => "Net loss {$year}"];
        }

        $entry = $this->poster->post($company, new JournalDraft(CarbonImmutable::create($year, 12, 31)->startOfDay(), "Year-end closing entry {$year}", $lines, self::SOURCE, $this->key($company, $year)), $user);
        $this->log->log('year_end.closed', "Closed {$year}; net surplus ₱{$net}", $entry, company: $company, userId: $user->id);

        return $entry;
    }

    private function key(Company $company, int $year): string
    {
        return "year_end:{$company->id}:{$year}";
    }

    /** @return numeric-string */
    private function net(Company $company, int $year): string
    {
        $net = '0.00';
        foreach ($this->balances($company, $year) as $balance) {
            $net = bcadd($net, $balance, 2);
        }

        return $net;
    }

    /**
     * Credit minus debit of each income-statement account for the year, ignoring zero balances.
     *
     * @return array<string, numeric-string>
     */
    private function balances(Company $company, int $year): array
    {
        $sums = JournalLine::withoutGlobalScopes()->where('company_id', $company->id)->whereBetween('entry_date', ["{$year}-01-01", "{$year}-12-31"])
            ->whereNotIn('journal_entry_id', fn ($q) => $q->select('id')->from('journal_entries')->where('company_id', $company->id)->where('source', self::SOURCE))
            ->toBase()->groupBy('account_id')->selectRaw('account_id, SUM(debit) as d, SUM(credit) as c')->get()->keyBy('account_id');
        $out = [];
        foreach (Account::withoutGlobalScopes()->where('company_id', $company->id)->where('class', '>=', 4)->orderBy('code')->get() as $account) {
            $sum = $sums->get($account->id);
            if (! $sum) {
                continue;
            }
            $balance = bcsub(number_format(round((float) $sum->c, 2), 2, '.', ''), number_format(round((float) $sum->d, 2), 2, '.', ''), 2);
            if (bccomp($balance, '0', 2) !== 0) {
                $out[$account->code] = $balance;
            }
        }

        return $out;
    }
}
