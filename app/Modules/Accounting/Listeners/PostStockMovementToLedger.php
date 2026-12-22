<?php

namespace App\Modules\Accounting\Listeners;

use App\Models\User;
use App\Modules\Accounting\Services\JournalDraft;
use App\Modules\Accounting\Services\JournalPoster;
use App\Modules\Foundation\Events\StockMovementRecorded;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;

/**
 * Keeps the GL inventory account equal to the stock ledger: opening balances, adjustments and goods
 * receipts post here. A receipt's offset is "Other Payables" (goods received, not yet invoiced); the vendor
 * invoice clears it. A delivery posts the cost of sales. A plain issue and a transfer post nothing.
 *
 * Runs inside Inventory's transaction: if the journal cannot post, the stock movement is rolled back too.
 */
class PostStockMovementToLedger
{
    public const INVENTORY = '11510';

    public const LOSS = '51200';

    /** Opening stock is balanced against undivided surplus until the cooperative's opening entries say otherwise. */
    public const OPENING_OFFSET = '30400';

    /** Goods received but not yet invoiced. Purchasing clears it when the vendor invoice posts. */
    public const RECEIVED_NOT_INVOICED = '21290';

    public const COST_OF_SALES = '51000';

    public function __construct(private JournalPoster $poster, private CompanyModules $modules) {}

    public function handle(StockMovementRecorded $event): void
    {
        $company = Company::find($event->companyId);
        if (! $company || ! $this->modules->isEnabled($company, 'accounting')) {
            return;
        }

        $increase = bccomp($event->value, '0', 2) > 0;
        $amount = ltrim($event->value, '-');
        if (bccomp($amount, '0', 2) === 0) {
            return;
        }

        $offset = match ($event->kind) {
            'opening' => self::OPENING_OFFSET,
            'adjustment' => self::LOSS,
            'receipt', 'vendor_return' => self::RECEIVED_NOT_INVOICED,
            'delivery' => self::COST_OF_SALES,
            default => null,
        };
        if ($offset === null) {
            return;
        }

        $lines = $increase
            ? [['account' => self::INVENTORY, 'debit' => $amount], ['account' => $offset, 'credit' => $amount]]
            : [['account' => $offset, 'debit' => $amount], ['account' => self::INVENTORY, 'credit' => $amount]];

        $this->poster->post($company, new JournalDraft(
            date: $event->date,
            memo: match ($event->kind) {
                'opening' => 'Opening stock ',
                'receipt' => 'Goods received ',
                'vendor_return' => 'Goods returned to vendor ',
                'delivery' => 'Cost of goods delivered ',
                default => 'Stock adjustment ',
            }.$event->reference,
            lines: $lines,
            source: 'stock_movement',
            idempotencyKey: "stock_movement:{$event->movementId}",
        ), $event->userId ? User::find($event->userId) : null);
    }
}
