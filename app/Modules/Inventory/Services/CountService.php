<?php

namespace App\Modules\Inventory\Services;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Products\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Physical counts: make a sheet from what the books say, enter what was counted, post the differences as adjustments. */
class CountService
{
    public function __construct(private DocumentNumberGenerator $numbers, private StockLedger $ledger, private ActivityLogger $log) {}

    public function start(Company $company, User $user, Warehouse $warehouse, CarbonImmutable $date, ?string $note): StockCount
    {
        if ($warehouse->company_id !== $company->id || ! $warehouse->is_active) {
            throw new StockException('Choose an active warehouse to count.');
        }
        $balances = StockBalance::withoutGlobalScopes()->where(['company_id' => $company->id, 'warehouse_id' => $warehouse->id])->where('quantity', '>', 0)->orderBy('product_id')->get();
        if ($balances->isEmpty()) {
            throw new StockException('There is no stock in this warehouse to count.');
        }

        return DB::transaction(function () use ($company, $user, $warehouse, $date, $note, $balances) {
            $count = StockCount::create([
                'company_id' => $company->id, 'number' => $this->numbers->next($company, 'PC', $date), 'warehouse_id' => $warehouse->id,
                'count_date' => $date->toDateString(), 'status' => StockCount::DRAFT, 'note' => $note, 'created_by' => $user->id,
            ]);
            foreach ($balances as $b) {
                $count->lines()->create(['product_id' => $b->product_id, 'system_quantity' => $b->quantity]);
            }
            $this->log->log('stock_count.started', "Started {$count->number} for {$warehouse->name}", $count, company: $company, userId: $user->id);

            return $count;
        });
    }

    /**
     * Saves counted quantities, keyed by line id. A blank means "not counted yet" and is left out of posting.
     *
     * @param  array<int|string, mixed>  $counted
     */
    public function record(StockCount $count, array $counted): void
    {
        $this->expectDraft($count, 'edited');
        DB::transaction(function () use ($count, $counted) {
            foreach ($count->lines as $line) {
                if (! array_key_exists($line->id, $counted)) {
                    continue;
                }
                $v = $counted[$line->id];
                if ($v === null || $v === '') {
                    $line->update(['counted_quantity' => null]);

                    continue;
                }
                $line->update(['counted_quantity' => $this->quantity($v)]);
            }
        });
    }

    /** Variances are measured against what is on hand now, so a sale during the count is not booked as a loss. */
    public function post(StockCount $count, Company $company, User $user): StockCount
    {
        $this->expectDraft($count, 'posted');
        $count->load('lines');
        if ($count->lines->every(fn ($l) => $l->counted_quantity === null)) {
            throw new StockException('Enter at least one counted quantity before posting.');
        }
        $warehouse = Warehouse::withoutGlobalScopes()->findOrFail($count->warehouse_id);
        $date = CarbonImmutable::parse($count->count_date);

        return DB::transaction(function () use ($count, $company, $user, $warehouse, $date) {
            foreach ($count->lines as $line) {
                if ($line->counted_quantity === null) {
                    continue;
                }
                $product = Product::withoutGlobalScopes()->findOrFail($line->product_id);
                $onHand = $this->quantity(StockBalance::withoutGlobalScopes()->where(['company_id' => $company->id, 'product_id' => $product->id, 'warehouse_id' => $warehouse->id])->value('quantity') ?? '0');
                $variance = bcsub((string) $line->counted_quantity, $onHand, 4);
                if (bccomp($variance, '0', 4) === 0) {
                    $line->update(['variance_quantity' => '0.0000', 'variance_value' => '0.00']);

                    continue;
                }
                $movement = $this->ledger->adjust($company, $product, $warehouse, $variance, 'count_variance', $date, $user, note: "Count {$count->number}");
                $line->update(['variance_quantity' => $variance, 'variance_value' => $movement->value]);
            }
            $count->update(['status' => StockCount::POSTED, 'posted_by' => $user->id, 'posted_at' => now()]);
            $this->log->log('stock_count.posted', "Posted {$count->number}", $count, userId: $user->id);

            return $count;
        });
    }

    private function expectDraft(StockCount $count, string $action): void
    {
        if ($count->status !== StockCount::DRAFT) {
            throw new StockException("A {$count->status} count cannot be {$action}.");
        }
    }

    /** @return numeric-string */
    private function quantity(mixed $v): string
    {
        $s = is_scalar($v) ? (string) $v : '';
        if (! is_numeric($s) || bccomp($s, '0', 4) < 0) {
            throw new StockException('A counted quantity must be zero or more.');
        }

        return bcadd($s, '0', 4);
    }
}
