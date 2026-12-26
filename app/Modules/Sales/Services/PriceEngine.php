<?php

namespace App\Modules\Sales\Services;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Models\Company;
use App\Modules\Products\Models\Product;
use App\Modules\Sales\Models\CustomerProfile;
use App\Modules\Sales\Models\PriceRule;

/**
 * What a customer pays for an item. Every active rule that fits the customer, product, quantity and date is tried;
 * the one that saves the customer most wins. Rules never stack.
 */
class PriceEngine
{
    /**
     * The quote for a line in another of the item's units (a box of 24 where the list price is per pack): the
     * quantity is counted in the sales unit for the rules, then the price and free goods are given back per line unit.
     *
     * @param  numeric-string  $quantity  in the line's unit
     * @param  numeric-string  $factor  base units in the line's unit
     * @return array{list: numeric-string, unit: numeric-string, free: numeric-string, rule: string|null, saves: numeric-string}
     */
    public function quoteIn(Company $company, ?int $contactId, Product $product, string $quantity, string $date, string $factor): array
    {
        $usual = $product->factorFor($product->salesUnitId()) ?? '1.0000';
        $ratio = bcdiv($factor, $usual, 8);
        $quote = $this->quote($company, $contactId, $product, bcmul($quantity, $ratio, 4), $date);
        if (bccomp($ratio, '1', 8) === 0) {
            return $quote;
        }

        return [
            'list' => bcmul($quote['list'], $ratio, 4), 'unit' => bcmul($quote['unit'], $ratio, 4), 'free' => bcdiv($quote['free'], $ratio, 4),
            'rule' => $quote['rule'], 'saves' => $quote['saves'],
        ];
    }

    /**
     * @param  numeric-string  $quantity  in the product's sales unit
     * @return array{list: numeric-string, unit: numeric-string, free: numeric-string, rule: string|null, saves: numeric-string}
     */
    public function quote(Company $company, ?int $contactId, Product $product, string $quantity, string $date): array
    {
        $list = SalesMath::decimal($product->list_price);
        $best = ['list' => $list, 'unit' => $list, 'free' => '0.0000', 'rule' => null, 'saves' => '0.00'];
        $type = $this->customerType($company, $contactId);

        $rules = PriceRule::withoutGlobalScopes()->where(['company_id' => $company->id, 'is_active' => true])
            ->where(fn ($q) => $q->whereNull('product_id')->orWhere('product_id', $product->id))
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $date))
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date))
            ->orderBy('id')->get();

        foreach ($rules as $rule) {
            if (! $this->fits($rule, $contactId, $type)) {
                continue;
            }
            $try = $this->apply($rule, $list, $quantity);
            if ($try !== null && bccomp($try['saves'], $best['saves'], 2) > 0) {
                $best = ['list' => $list, 'unit' => $try['unit'], 'free' => $try['free'], 'rule' => $rule->name, 'saves' => $try['saves']];
            }
        }

        return $best;
    }

    /**
     * @param  numeric-string  $list
     * @param  numeric-string  $quantity
     * @return array{unit: numeric-string, free: numeric-string, saves: numeric-string}|null
     */
    private function apply(PriceRule $rule, string $list, string $quantity): ?array
    {
        $min = SalesMath::decimal($rule->min_quantity ?? 0);
        if ($rule->rule === 'percent' || $rule->rule === 'volume') {
            if ($rule->rule === 'volume' && bccomp($quantity, $min, 4) < 0) {
                return null;
            }
            $unit = bcadd(bcmul($list, bcsub('1', bcdiv(SalesMath::decimal($rule->percent ?? 0), '100', 8), 8), 8), '0', 4);
        } elseif ($rule->rule === 'fixed') {
            if (bccomp($quantity, $min, 4) < 0) {
                return null;
            }
            $unit = SalesMath::decimal($rule->fixed_price ?? 0);
        } elseif ($rule->rule === 'free_goods') {
            $buy = SalesMath::decimal($rule->buy_quantity ?? 0);
            if (bccomp($buy, '0', 4) <= 0) {
                return null;
            }
            $sets = bcdiv($quantity, $buy, 0);
            $free = bcmul($sets, SalesMath::decimal($rule->get_quantity ?? 0), 4);

            return ['unit' => $list, 'free' => $free, 'saves' => bcadd(bcmul($free, $list, 4), '0', 2)];
        } else {
            return null;
        }
        if (bccomp($unit, $list, 4) >= 0) {
            return null;
        }

        return ['unit' => $unit, 'free' => '0.0000', 'saves' => bcadd(bcmul(bcsub($list, $unit, 4), $quantity, 4), '0', 2)];
    }

    private function fits(PriceRule $rule, ?int $contactId, ?string $type): bool
    {
        return match ($rule->audience) {
            'all' => true,
            'type' => $type !== null && $rule->customer_type === $type,
            'customer' => $contactId !== null && $rule->contact_id === $contactId,
            default => false,
        };
    }

    /** The customer's type: from its Sales profile, else member if the contact is a member, else trade. */
    public function customerType(Company $company, ?int $contactId): ?string
    {
        if ($contactId === null) {
            return null;
        }
        $profile = CustomerProfile::withoutGlobalScopes()->where(['company_id' => $company->id, 'contact_id' => $contactId])->first();
        if ($profile) {
            return $profile->customer_type;
        }
        $contact = Contact::withoutGlobalScopes()->where('company_id', $company->id)->find($contactId);

        return $contact?->is_member ? 'member' : 'trade';
    }
}
