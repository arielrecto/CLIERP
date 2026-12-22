<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Models\AssetCategory;
use App\Modules\Accounting\Models\AssetDepreciation;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The fixed-asset register and straight-line depreciation: (cost − salvage) ÷ life in months.
 * An asset starts depreciating in the month it was bought; the last month takes whatever is left, so it never goes below salvage.
 */
class FixedAssetService
{
    public function __construct(
        private JournalPoster $poster, private DocumentNumberGenerator $numbers, private ActivityLogger $log,
    ) {}

    /**
     * Adds an asset to the register. With a credit account it also books the purchase: debit the asset account, credit that account.
     */
    public function register(Company $company, User $user, AssetCategory $category, string $name, CarbonImmutable $purchased, string $cost, string $salvage, ?int $lifeMonths, ?string $serial, ?string $creditAccount): FixedAsset
    {
        $cost = $this->money($cost);
        $salvage = $this->money($salvage);
        if (bccomp($cost, '0', 2) <= 0) {
            throw new JournalException('The cost must be more than zero.');
        }
        if (bccomp($salvage, $cost, 2) > 0) {
            throw new JournalException('The salvage value cannot be more than the cost.');
        }
        $life = $lifeMonths ?? $category->life_months;
        if ($category->depreciable && ($life === null || $life < 1)) {
            throw new JournalException('Enter the useful life in months; this category has no default.');
        }
        if (! $category->depreciable) {
            $life = null;
        }

        return DB::transaction(function () use ($company, $user, $category, $name, $purchased, $cost, $salvage, $life, $serial, $creditAccount) {
            $asset = FixedAsset::withoutGlobalScopes()->create([
                'company_id' => $company->id, 'number' => $this->numbers->next($company, 'FA', $purchased), 'name' => $name, 'asset_category_id' => $category->id,
                'purchase_date' => $purchased->toDateString(), 'cost' => $cost, 'salvage_value' => $category->depreciable ? $salvage : '0.00', 'life_months' => $life,
                'accumulated' => '0.00', 'status' => FixedAsset::ACTIVE, 'serial_no' => $serial, 'created_by' => $user->id,
            ]);
            if ($creditAccount !== null && $creditAccount !== '') {
                $entry = $this->poster->post($company, new JournalDraft($purchased, "Purchase of {$asset->number} {$name}", [
                    ['account' => $category->asset_account, 'debit' => $cost, 'memo' => $asset->number],
                    ['account' => $creditAccount, 'credit' => $cost, 'memo' => $asset->number],
                ], 'fixed_asset', "fixed_asset:{$asset->id}"), $user);
                $asset->update(['acquisition_journal' => $entry->number]);
            }
            $this->log->log('fixed_asset.registered', "Registered {$asset->number} {$name}", $asset, company: $company, userId: $user->id);

            return $asset;
        });
    }

    /**
     * Depreciation due for one asset in a month, or zero when it has not started, is finished or was already run.
     *
     * @return numeric-string
     */
    public function dueFor(FixedAsset $asset, CarbonImmutable $month): string
    {
        $start = CarbonImmutable::parse($asset->purchase_date)->startOfMonth();
        if ($asset->life_months === null || $asset->status !== FixedAsset::ACTIVE || $month->startOfMonth()->lt($start)) {
            return '0.00';
        }
        $depreciable = bcsub((string) $asset->cost, (string) $asset->salvage_value, 2);
        $remaining = bcsub($depreciable, (string) $asset->accumulated, 2);
        if (bccomp($remaining, '0', 2) <= 0) {
            return '0.00';
        }
        $monthsIn = (int) $start->diffInMonths($month->startOfMonth()) + 1;
        $monthly = bcadd(bcdiv($depreciable, (string) $asset->life_months, 6), '0.005', 2);

        return $monthsIn >= $asset->life_months || bccomp($monthly, $remaining, 2) > 0 ? $remaining : $monthly;
    }

    /**
     * Runs every month up to and including the given one that has not been run, oldest first, one journal a month.
     *
     * @return array{months: int, amount: numeric-string}
     */
    public function runThrough(Company $company, User $user, CarbonImmutable $through): array
    {
        $months = 0;
        $total = '0.00';
        $assets = FixedAsset::withoutGlobalScopes()->with('category')->where(['company_id' => $company->id, 'status' => FixedAsset::ACTIVE])->whereNotNull('life_months')->get();
        if ($assets->isEmpty()) {
            return ['months' => 0, 'amount' => $total];
        }
        $month = CarbonImmutable::parse((string) $assets->min(fn (FixedAsset $a) => $a->purchase_date->toDateString()))->startOfMonth();
        $last = $through->startOfMonth()->toDateString();
        while ($month->toDateString() <= $last) {
            $amount = DB::transaction(fn () => $this->runMonth($company, $user, $month));
            if (bccomp($amount, '0', 2) > 0) {
                $months++;
                $total = bcadd($total, $amount, 2);
            }
            $month = $month->addMonth();
        }

        return ['months' => $months, 'amount' => $total];
    }

    /** @return numeric-string the month's depreciation, zero when nothing was due */
    private function runMonth(Company $company, User $user, CarbonImmutable $month): string
    {
        $done = AssetDepreciation::query()->whereDate('period', $month->toDateString())->pluck('fixed_asset_id')->all();
        $rows = [];
        $debits = $credits = [];
        $total = '0.00';
        foreach (FixedAsset::withoutGlobalScopes()->with('category')->where(['company_id' => $company->id, 'status' => FixedAsset::ACTIVE])->whereNotNull('life_months')->orderBy('id')->get() as $asset) {
            $category = $asset->category;
            if (in_array($asset->id, $done, true) || $category->expense_account === null || $category->accumulated_account === null) {
                continue;
            }
            $amount = $this->dueFor($asset, $month);
            if (bccomp($amount, '0', 2) <= 0) {
                continue;
            }
            $rows[] = [$asset, $amount];
            $debits[$category->expense_account] = bcadd($debits[$category->expense_account] ?? '0.00', $amount, 2);
            $credits[$category->accumulated_account] = bcadd($credits[$category->accumulated_account] ?? '0.00', $amount, 2);
            $total = bcadd($total, $amount, 2);
        }
        if ($rows === []) {
            return '0.00';
        }
        $lines = [];
        foreach ($debits as $account => $amount) {
            $lines[] = ['account' => (string) $account, 'debit' => $amount, 'memo' => 'Depreciation '.$month->format('Y-m')];
        }
        foreach ($credits as $account => $amount) {
            $lines[] = ['account' => (string) $account, 'credit' => $amount, 'memo' => 'Depreciation '.$month->format('Y-m')];
        }
        $key = 'depreciation:'.$month->format('Y-m').':'.md5(implode(',', array_map(fn (array $r) => $r[0]->id, $rows)));
        $entry = $this->poster->post($company, new JournalDraft($month->endOfMonth()->startOfDay(), 'Depreciation for '.$month->format('F Y'), $lines, 'depreciation', $key), $user);
        foreach ($rows as [$asset, $amount]) {
            AssetDepreciation::create(['fixed_asset_id' => $asset->id, 'period' => $month->toDateString(), 'amount' => $amount, 'journal_number' => $entry->number]);
            $accumulated = bcadd((string) $asset->accumulated, $amount, 2);
            $finished = bccomp($accumulated, bcsub((string) $asset->cost, (string) $asset->salvage_value, 2), 2) >= 0;
            $asset->update(['accumulated' => $accumulated, 'status' => $finished ? FixedAsset::FULLY_DEPRECIATED : FixedAsset::ACTIVE]);
        }
        $this->log->log('depreciation.run', 'Depreciation for '.$month->format('F Y').": ₱{$total}", null, company: $company, userId: $user->id);

        return $total;
    }

    /** @return numeric-string */
    private function money(string $value): string
    {
        return is_numeric($value) ? bcadd($value, '0', 2) : '0.00';
    }
}
