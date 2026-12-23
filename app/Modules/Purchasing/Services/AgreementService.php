<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Products\Models\Product;
use App\Modules\Purchasing\Models\Agreement;

/** Negotiated vendor price rules, and what each one would charge for a given quantity. */
class AgreementService
{
    public const TYPES = ['volume' => 'Volume discount', 'tiered' => 'Tiered price', 'fixed' => 'Fixed price', 'free_goods' => 'Free goods', 'payment_discount' => 'Payment discount', 'rebate' => 'Rebate'];

    public function __construct(private DocumentNumberGenerator $numbers, private ActivityLogger $log) {}

    /** @param  array<string, mixed>  $data */
    public function create(Company $company, User $user, array $data): Agreement
    {
        $vendor = Contact::withoutGlobalScopes()->where('company_id', $company->id)->find((int) $data['vendor_id']);
        if (! $vendor || ! $vendor->is_vendor) {
            throw new PurchasingException('Choose a vendor.');
        }
        $productId = ($data['product_id'] ?? null) ? (int) $data['product_id'] : null;
        if ($productId !== null && ! Product::withoutGlobalScopes()->where('company_id', $company->id)->whereKey($productId)->exists()) {
            throw new PurchasingException('The item does not exist.');
        }
        $type = (string) $data['type'];
        if (! isset(self::TYPES[$type])) {
            throw new PurchasingException('Unknown agreement type.');
        }
        $basePrice = isset($data['base_price']) && $data['base_price'] !== '' ? DocumentMath::decimal($data['base_price']) : null;
        $priced = in_array($type, ['volume', 'tiered', 'fixed', 'free_goods', 'payment_discount'], true);
        if ($priced && ($productId === null || $basePrice === null)) {
            throw new PurchasingException('This type needs an item and its normal price.');
        }
        if (strcmp((string) $data['valid_to'], (string) $data['valid_from']) < 0) {
            throw new PurchasingException('The agreement cannot end before it starts.');
        }

        $agreement = Agreement::create([
            'company_id' => $company->id, 'number' => $this->numbers->next($company, 'AG'), 'vendor_id' => $vendor->id, 'product_id' => $productId,
            'type' => $type, 'base_price' => $basePrice, 'rule' => $this->rule($type, (array) ($data['rule'] ?? [])),
            'valid_from' => $data['valid_from'], 'valid_to' => $data['valid_to'], 'is_active' => true, 'notes' => $data['notes'] ?? null,
        ]);
        $this->log->log('agreement.created', "Created {$agreement->number} with {$vendor->name}", $agreement, company: $company, userId: $user->id);

        return $agreement;
    }

    /**
     * The term and notes of an agreement can be extended or corrected; the price rule itself is fixed once signed.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Agreement $agreement, User $user, array $data): void
    {
        if (strcmp((string) $data['valid_to'], (string) $data['valid_from']) < 0) {
            throw new PurchasingException('The agreement cannot end before it starts.');
        }
        $agreement->update(['valid_from' => $data['valid_from'], 'valid_to' => $data['valid_to'], 'notes' => $data['notes'] ?? null]);
        $this->log->log('agreement.updated', "Updated {$agreement->number}", $agreement, userId: $user->id);
    }

    public function setActive(Agreement $agreement, bool $active, User $user): void
    {
        $agreement->update(['is_active' => $active]);
        $this->log->log('agreement.updated', ($active ? 'Reactivated ' : 'Ended ').$agreement->number, $agreement, userId: $user->id);
    }

    /** active, expiring (30 days or fewer left), expired, upcoming or ended. */
    public function state(Agreement $a, ?string $today = null): string
    {
        $today ??= now()->toDateString();
        if (! $a->is_active) {
            return 'ended';
        }
        if ($today < $a->valid_from->toDateString()) {
            return 'upcoming';
        }
        if ($today > $a->valid_to->toDateString()) {
            return 'expired';
        }

        return now()->parse($today)->startOfDay()->diffInDays($a->valid_to) <= 30 ? 'expiring' : 'active';
    }

    /**
     * What the agreement charges for this quantity.
     *
     * @param  numeric-string  $quantity
     * @return array{unit_price: numeric-string, free_quantity: numeric-string, total: numeric-string, saving: numeric-string, note: string|null}
     */
    public function price(Agreement $a, string $quantity): array
    {
        $base = $a->base_price ?? '0.0000';
        $unit = $base;
        $free = '0.0000';
        $note = null;
        $r = $a->rule;
        $num = fn (string $k): string => DocumentMath::decimal($r[$k] ?? 0);

        switch ($a->type) {
            case 'volume':
                if (bccomp($quantity, $num('min'), 4) >= 0) {
                    $unit = bcmul($base, bcsub('1', bcdiv($num('pct'), '100', 8), 8), 4);
                } else {
                    $note = 'Order '.rtrim(rtrim(bcsub($num('min'), $quantity, 4), '0'), '.').' more to get '.rtrim(rtrim($num('pct'), '0'), '.').'% off.';
                }
                break;
            case 'tiered':
                $tiers = is_array($r['tiers'] ?? null) ? $r['tiers'] : [];
                usort($tiers, fn ($x, $y) => (float) $x['min'] <=> (float) $y['min']);
                foreach ($tiers as $t) {
                    if (is_array($t) && bccomp($quantity, DocumentMath::decimal($t['min'] ?? 0), 4) >= 0) {
                        $unit = DocumentMath::decimal($t['price'] ?? 0);
                    }
                }
                break;
            case 'fixed':
                $unit = $num('price');
                break;
            case 'free_goods':
                $buy = $num('buy');
                $free = bccomp($buy, '0', 4) > 0 ? bcmul(bcdiv($quantity, $buy, 0), $num('get'), 4) : '0.0000';
                break;
            case 'payment_discount':
                $note = 'Pay within '.(int) ($r['days'] ?? 0).' days to save another ₱'.number_format((float) bcmul(bcmul($base, $quantity, 4), bcdiv($num('pct'), '100', 8), 2), 2).'.';
                break;
            case 'rebate':
                $note = 'Credited at year end once purchases pass ₱'.number_format((float) $num('threshold'), 2).'.';
                break;
        }

        $total = bcmul($unit, $quantity, 2);
        $saving = bcadd(bcsub(bcmul($base, $quantity, 2), $total, 2), bcmul($free, $base, 2), 2);

        return ['unit_price' => $unit, 'free_quantity' => $free, 'total' => $total, 'saving' => $saving, 'note' => $note];
    }

    /** The lowest agreed unit price in force for this vendor and item, or null when no agreement sets a price. */
    public function priceFor(Company $company, int $vendorId, int $productId, string $quantity, string $date): ?string
    {
        $best = null;
        $agreements = Agreement::withoutGlobalScopes()->where(['company_id' => $company->id, 'vendor_id' => $vendorId, 'product_id' => $productId, 'is_active' => true])
            ->whereDate('valid_from', '<=', $date)->whereDate('valid_to', '>=', $date)->whereIn('type', ['volume', 'tiered', 'fixed'])->get();
        foreach ($agreements as $a) {
            $p = $this->price($a, DocumentMath::decimal($quantity))['unit_price'];
            if ($best === null || bccomp($p, $best, 4) < 0) {
                $best = $p;
            }
        }

        return $best;
    }

    /**
     * @param  array<mixed>  $in
     * @return array<string, mixed>
     */
    private function rule(string $type, array $in): array
    {
        $n = function (string $k, bool $required = true) use ($in): float {
            $v = $in[$k] ?? null;
            if (! is_numeric($v) || (float) $v < 0) {
                throw new PurchasingException('Fill in the rule: '.str_replace('_', ' ', $k).' must be a number.');
            }

            return (float) $v;
        };
        $pct = function (string $k) use ($n): float {
            $v = $n($k);
            if ($v > 100) {
                throw new PurchasingException('A percentage cannot be over 100.');
            }

            return $v;
        };

        return match ($type) {
            'volume' => ['min' => $n('min'), 'pct' => $pct('pct')],
            'fixed' => ['price' => $n('price')],
            'free_goods' => ['buy' => $n('buy'), 'get' => $n('get')],
            'payment_discount' => ['pct' => $pct('pct'), 'days' => (int) $n('days')],
            'rebate' => ['pct' => $pct('pct'), 'threshold' => $n('threshold')],
            'tiered' => ['tiers' => $this->tiers($in['tiers'] ?? null)],
            default => [],
        };
    }

    /** @return list<array{min: float, price: float}> */
    private function tiers(mixed $in): array
    {
        if (! is_array($in) || $in === []) {
            throw new PurchasingException('Add at least one price tier.');
        }
        $out = [];
        foreach ($in as $t) {
            if (! is_array($t) || ! is_numeric($t['min'] ?? null) || ! is_numeric($t['price'] ?? null) || (float) $t['min'] < 0 || (float) $t['price'] < 0) {
                throw new PurchasingException('Each tier needs a minimum quantity and a price.');
            }
            $out[] = ['min' => (float) $t['min'], 'price' => (float) $t['price']];
        }
        usort($out, fn ($a, $b) => $a['min'] <=> $b['min']);

        return $out;
    }
}
