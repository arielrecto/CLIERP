<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Products\Models\Product;
use App\Modules\Sales\Models\CustomerProfile;
use App\Modules\Sales\Models\PriceRule;
use App\Modules\Sales\Services\PriceEngine;
use App\Modules\Sales\Services\SalesMath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Price lists, customer deals and promos, plus a price check that shows what a customer would pay. */
class PriceRuleController extends Controller
{
    use ResolvesCompany;

    public function __construct(private PriceEngine $engine, private SalesFormData $form) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $kind = (string) $request->query('kind', '');
        $today = now($company->timezone)->toDateString();
        $all = PriceRule::orderByDesc('id')->get();
        $products = Product::pluck('name', 'id');
        $customers = Contact::pluck('name', 'id');
        $live = fn (PriceRule $r): bool => $r->is_active && ($r->valid_from === null || $r->valid_from->toDateString() <= $today) && ($r->valid_to === null || $r->valid_to->toDateString() >= $today);

        return Inertia::render('sales/PriceRules', [
            'filters' => ['kind' => $kind], 'kinds' => PriceRule::KINDS, 'rules' => $all->when($kind !== '', fn ($c) => $c->where('kind', $kind))->values()->map(fn (PriceRule $r) => [
                'id' => $r->id, 'name' => $r->name, 'kind' => $r->kind, 'audience' => $r->audience, 'customer_type' => $r->customer_type, 'customer' => $r->contact_id ? ($customers[$r->contact_id] ?? null) : null,
                'product' => $r->product_id ? ($products[$r->product_id] ?? null) : null, 'rule' => $r->rule, 'percent' => $r->percent === null ? null : (string) $r->percent, 'fixed_price' => $r->fixed_price === null ? null : (string) $r->fixed_price,
                'min_quantity' => $r->min_quantity === null ? null : (string) $r->min_quantity, 'buy' => $r->buy_quantity === null ? null : (string) $r->buy_quantity, 'get' => $r->get_quantity === null ? null : (string) $r->get_quantity,
                'valid_from' => $r->valid_from?->toDateString(), 'valid_to' => $r->valid_to?->toDateString(), 'active' => $r->is_active, 'live' => $live($r),
            ]),
            'kpis' => ['active' => $all->filter($live)->count(), 'promos' => $all->filter(fn (PriceRule $r) => $r->kind === 'promo' && $live($r))->count(), 'deals' => $all->filter(fn (PriceRule $r) => $r->kind === 'deal' && $live($r))->count()],
            'ruleTypes' => PriceRule::RULES, 'customerTypes' => CustomerProfile::TYPES,
            ...$this->form->for($company), 'today' => $today,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'kind' => ['required', Rule::in(PriceRule::KINDS)], 'audience' => ['required', Rule::in(PriceRule::AUDIENCES)],
            'customer_type' => ['nullable', 'required_if:audience,type', Rule::in(CustomerProfile::TYPES)], 'contact_id' => ['nullable', 'required_if:audience,customer', 'integer'],
            'product_id' => ['nullable', 'integer'], 'rule' => ['required', Rule::in(PriceRule::RULES)],
            'percent' => ['nullable', 'required_if:rule,percent,volume', 'numeric', 'gt:0', 'lt:100'], 'fixed_price' => ['nullable', 'required_if:rule,fixed', 'numeric', 'min:0', 'max:999999999'],
            'min_quantity' => ['nullable', 'required_if:rule,volume', 'numeric', 'gt:0', 'max:999999999'],
            'buy_quantity' => ['nullable', 'required_if:rule,free_goods', 'numeric', 'gt:0', 'max:999999999'], 'get_quantity' => ['nullable', 'required_if:rule,free_goods', 'numeric', 'gt:0', 'max:999999999'],
            'valid_from' => ['nullable', 'date'], 'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
        ]);
        if (($data['rule'] === 'free_goods' || $data['rule'] === 'fixed') && empty($data['product_id'])) {
            return back()->withErrors(['product_id' => 'Choose the product this rule applies to.']);
        }
        PriceRule::withoutGlobalScopes()->create([...$data, 'company_id' => $this->company()->id, 'is_active' => true]);
        Toast::success('Price rule added.');

        return back();
    }

    public function toggle(PriceRule $rule): RedirectResponse
    {
        $rule->update(['is_active' => ! $rule->is_active]);
        Toast::success($rule->is_active ? 'Rule switched on.' : 'Rule switched off.');

        return back();
    }

    public function check(Request $request): JsonResponse
    {
        $data = $request->validate(['contact_id' => ['nullable', 'integer'], 'product_id' => ['required', 'integer'], 'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'], 'unit_id' => ['nullable', 'integer']]);
        $company = $this->company();
        $product = Product::with(['baseUnit', 'purchaseUnit', 'salesUnit'])->findOrFail((int) $data['product_id']);
        $qty = SalesMath::decimal($data['quantity']);
        $factor = $product->factorFor(isset($data['unit_id']) ? (int) $data['unit_id'] : $product->salesUnitId()) ?? abort(422, 'The item is not sold in that unit.');
        $quote = $this->engine->quoteIn($company, isset($data['contact_id']) ? (int) $data['contact_id'] : null, $product, $qty, now($company->timezone)->toDateString(), $factor);

        return response()->json([...$quote, 'total' => SalesMath::round(bcmul($quote['unit'], $qty, 8))]);
    }
}
