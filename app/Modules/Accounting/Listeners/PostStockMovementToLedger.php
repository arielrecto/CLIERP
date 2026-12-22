<?php

namespace App\Modules\Accounting\Listeners;

use App\Models\User;
use App\Modules\Accounting\Services\JournalDraft;
use App\Modules\Accounting\Services\JournalPoster;
use App\Modules\Foundation\Events\StockMovementRecorded;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;

/**
 * Posts the stock movements that Inventory alone owns: opening balances and adjustments.
 * Receipts and issues are posted by the document that caused them (goods receipt, delivery), and a
 * transfer changes no total, so none of those are posted here.
 *
 * Runs inside Inventory's transaction: if the journal cannot post, the stock movement is rolled back too.
 */
class PostStockMovementToLedger
{
    public const INVENTORY = '11510';

    public const LOSS = '51200';

    /** Opening stock is balanced against undivided surplus until the cooperative's opening entries say otherwise. */
    public const OPENING_OFFSET = '30400';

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
            memo: ($event->kind === 'opening' ? 'Opening stock ' : 'Stock adjustment ').$event->reference,
            lines: $lines,
            source: 'stock_movement',
            idempotencyKey: "stock_movement:{$event->movementId}",
        ), $event->userId ? User::find($event->userId) : null);
    }
}
