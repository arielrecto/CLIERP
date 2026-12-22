<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Foundation\Contracts\WarehouseDirectory;
use App\Modules\Foundation\Events\GoodsAccepted;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Foundation\Services\PeriodGuard;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Receiving records what arrived and splits it into accepted and rejected. Only the accepted quantity enters
 * stock, through the GoodsAccepted event, so Purchasing works with Inventory switched off.
 */
class ReceivingService
{
    public function __construct(private DocumentNumberGenerator $numbers, private PeriodGuard $periods, private ActivityLogger $log) {}

    /**
     * @param  list<array{line_id: int|string, received: numeric-string|int|float, accepted: numeric-string|int|float, reject_reason?: string|null}>  $lines
     */
    public function receive(Company $company, PurchaseOrder $po, array $lines, CarbonImmutable $date, ?int $warehouseId, ?string $note, User $user): GoodsReceipt
    {
        if (! $po->isReceivable()) {
            throw new PurchasingException('Only an approved order with goods still due can be received.');
        }
        $this->periods->assertPostable($company, $date, $user);
        $warehouseId = $this->resolveWarehouse($company, $warehouseId);

        $orderLines = PurchaseOrderLine::where('purchase_order_id', $po->id)->get()->keyBy('id');
        $entries = [];
        foreach ($lines as $i => $line) {
            $n = $i + 1;
            $orderLine = $orderLines->get((int) $line['line_id']);
            if (! $orderLine) {
                throw new PurchasingException("Line {$n} is not on {$po->number}.");
            }
            $received = $this->qty($line['received']);
            $accepted = $this->qty($line['accepted']);
            if (bccomp($received, '0', 4) === 0 && bccomp($accepted, '0', 4) === 0) {
                continue;
            }
            if (bccomp($accepted, $received, 4) > 0) {
                throw new PurchasingException("Line {$n}: accepted cannot exceed received.");
            }
            $rejected = bcsub($received, $accepted, 4);
            if (bccomp($rejected, '0', 4) > 0 && trim((string) ($line['reject_reason'] ?? '')) === '') {
                throw new PurchasingException("Line {$n}: say why the rejected goods were refused.");
            }
            if (bccomp($accepted, $orderLine->outstanding(), 4) > 0) {
                throw new PurchasingException("Line {$n}: only {$orderLine->outstanding()} is still due.");
            }
            $entries[] = [$orderLine, $received, $accepted, $rejected, $line['reject_reason'] ?? null];
        }
        if ($entries === []) {
            throw new PurchasingException('Enter a received quantity for at least one line.');
        }

        return DB::transaction(function () use ($company, $po, $entries, $date, $warehouseId, $note, $user) {
            $gr = GoodsReceipt::create([
                'company_id' => $company->id, 'number' => $this->numbers->next($company, 'GR', $date), 'purchase_order_id' => $po->id,
                'warehouse_id' => $warehouseId, 'receipt_date' => $date->toDateString(), 'note' => $note, 'received_by' => $user->id,
            ]);
            foreach ($entries as [$orderLine, $received, $accepted, $rejected, $reason]) {
                $line = $gr->lines()->create([
                    'purchase_order_line_id' => $orderLine->id, 'received_quantity' => $received, 'accepted_quantity' => $accepted,
                    'rejected_quantity' => $rejected, 'reject_reason' => bccomp($rejected, '0', 4) > 0 ? $reason : null,
                ]);
                if (bccomp($accepted, '0', 4) > 0) {
                    $orderLine->update(['accepted_quantity' => bcadd((string) $orderLine->accepted_quantity, $accepted, 4)]);
                    // Stock is kept in base units; the cost per base unit is the line price over the unit factor.
                    event(new GoodsAccepted(
                        $company->id, $orderLine->product_id, $warehouseId, bcmul($accepted, (string) $orderLine->factor, 4),
                        bcdiv((string) $orderLine->unit_price, (string) $orderLine->factor, 4), $date, $gr->number, "goods_receipt_line:{$line->id}", $user->id,
                    ));
                }
            }
            $po->load('lines');
            $done = $po->lines->every(fn (PurchaseOrderLine $l) => bccomp((string) $l->accepted_quantity, (string) $l->quantity, 4) >= 0);
            $po->update(['status' => $done ? PurchaseOrder::RECEIVED : PurchaseOrder::PARTIALLY_RECEIVED]);
            $this->log->log('goods_receipt.created', "Received {$gr->number} against {$po->number}", $gr, company: $company, userId: $user->id);

            return $gr;
        });
    }

    /** With Inventory on a warehouse is required (the default one if none is chosen); without it there is none. */
    private function resolveWarehouse(Company $company, ?int $warehouseId): ?int
    {
        if (! app()->bound(WarehouseDirectory::class) || ! app(WarehouseDirectory::class)->enabledFor($company)) {
            return null;
        }
        $active = collect(app(WarehouseDirectory::class)->active($company));
        $chosen = $warehouseId ? $active->firstWhere('id', $warehouseId) : $active->firstWhere('is_default', true);
        if (! $chosen) {
            throw new PurchasingException('Choose an active warehouse to receive into.');
        }

        return $chosen['id'];
    }

    /** @return numeric-string */
    private function qty(mixed $value): string
    {
        $s = is_scalar($value) && $value !== '' ? (string) $value : '0';
        if (! is_numeric($s) || bccomp($s, '0', 4) < 0) {
            throw new PurchasingException('Quantities must be zero or more.');
        }

        return bcadd($s, '0', 4);
    }
}
