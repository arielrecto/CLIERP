<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Products\Models\Product;
use App\Modules\Purchasing\Http\Concerns\ReportsRuleBreaks;
use App\Modules\Purchasing\Models\Agreement;
use App\Modules\Purchasing\Services\AgreementService;
use App\Modules\Purchasing\Services\DocumentMath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgreementController extends Controller
{
    use ReportsRuleBreaks, ResolvesCompany;

    public function __construct(private AgreementService $service) {}

    public function index(Request $request): Response
    {
        $this->company();
        $type = array_key_exists((string) $request->query('type'), AgreementService::TYPES) ? (string) $request->query('type') : null;
        $all = Agreement::with(['vendor:id,name', 'product:id,sku,name'])->orderByDesc('id')->get();
        $states = $all->mapWithKeys(fn (Agreement $a) => [$a->id => $this->service->state($a)]);
        $rows = $all->when($type, fn ($c) => $c->where('type', $type))->values();

        return Inertia::render('purchasing/Agreements', [
            'filters' => ['type' => $type],
            'types' => AgreementService::TYPES,
            'agreements' => $rows->map(fn (Agreement $a) => [
                'id' => $a->id, 'number' => $a->number, 'vendor' => $a->vendor?->name, 'item' => $a->product ? "{$a->product->sku} · {$a->product->name}" : 'All items',
                'type' => $a->type, 'base_price' => $a->base_price, 'rule' => $a->rule, 'valid_from' => $a->valid_from->toDateString(), 'valid_to' => $a->valid_to->toDateString(),
                'state' => $states[$a->id], 'notes' => $a->notes, 'summary' => $this->summary($a),
            ]),
            'kpis' => [
                'in_force' => $states->filter(fn ($s) => in_array($s, ['active', 'expiring'], true))->count(),
                'expiring' => $states->filter(fn ($s) => $s === 'expiring')->count(),
                'vendors' => $all->filter(fn ($a) => in_array($states[$a->id], ['active', 'expiring'], true))->pluck('vendor_id')->unique()->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'vendor_id' => ['required', 'integer'], 'product_id' => ['nullable', 'integer'],
            'type' => ['required', 'in:'.implode(',', array_keys(AgreementService::TYPES))],
            'base_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'rule' => ['nullable', 'array'], 'valid_from' => ['required', 'date'], 'valid_to' => ['required', 'date'], 'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $a = $this->guard(fn () => $this->service->create($this->company(), $this->user($request), $data), 'type');
        Toast::success("Created {$a->number}.");

        return to_route('purchasing.agreements.show', $a);
    }

    /** A new agreement opens as the same blank sheet a saved one shows. */
    public function create(): Response
    {
        return Inertia::render('purchasing/Agreement', [
            'agreement' => null,
            'types' => AgreementService::TYPES,
            'vendors' => Contact::where(['is_vendor' => true, 'is_active' => true])->orderBy('name')->get(['id', 'name']),
            'products' => Product::where(['is_active' => true, 'can_buy' => true])->orderBy('sku')->get(['id', 'sku', 'name']),
            'today' => now()->toDateString(),
        ]);
    }

    public function show(Agreement $agreement): Response
    {
        $agreement->load(['vendor:id,name', 'product:id,sku,name']);

        return Inertia::render('purchasing/Agreement', [
            'agreement' => [
                'id' => $agreement->id, 'number' => $agreement->number, 'vendor' => $agreement->vendor?->name, 'vendor_id' => $agreement->vendor_id,
                'item' => $agreement->product ? "{$agreement->product->sku} · {$agreement->product->name}" : 'All items', 'type' => $agreement->type, 'base_price' => $agreement->base_price,
                'valid_from' => $agreement->valid_from->toDateString(), 'valid_to' => $agreement->valid_to->toDateString(), 'state' => $this->service->state($agreement),
                'notes' => $agreement->notes, 'summary' => $this->summary($agreement),
            ],
            'types' => AgreementService::TYPES,
        ]);
    }

    public function update(Request $request, Agreement $agreement): RedirectResponse
    {
        $data = $request->validate(['valid_from' => ['required', 'date'], 'valid_to' => ['required', 'date'], 'notes' => ['nullable', 'string', 'max:255']]);
        $this->guard(fn () => $this->service->update($agreement, $this->user($request), $data), 'valid_to');
        Toast::success("{$agreement->number} saved.");

        return back();
    }

    public function toggle(Request $request, Agreement $agreement): RedirectResponse
    {
        $this->service->setActive($agreement, ! $agreement->is_active, $this->user($request));
        Toast::success($agreement->is_active ? "{$agreement->number} is in force again." : "{$agreement->number} has ended.");

        return back();
    }

    /** What an agreement would charge for a quantity, without saving anything. */
    public function check(Request $request, Agreement $agreement): JsonResponse
    {
        $q = $request->validate(['quantity' => ['required', 'numeric', 'gt:0', 'max:999999999']]);

        return response()->json($this->service->price($agreement, DocumentMath::decimal($q['quantity'])));
    }

    private function summary(Agreement $a): string
    {
        $r = $a->rule;
        $n = fn (string $k): string => rtrim(rtrim(number_format((float) ($r[$k] ?? 0), 4, '.', ','), '0'), '.');

        return match ($a->type) {
            'volume' => "Less {$n('pct')}% for {$n('min')}+ units",
            'fixed' => 'Fixed at ₱'.number_format((float) ($r['price'] ?? 0), 2).' for the whole term',
            'free_goods' => "Buy {$n('buy')}, get {$n('get')} free",
            'payment_discount' => "Extra {$n('pct')}% off if paid within ".(int) ($r['days'] ?? 0).' days',
            'rebate' => "{$n('pct')}% rebate on yearly purchases over ₱".number_format((float) ($r['threshold'] ?? 0), 2),
            'tiered' => collect(is_array($r['tiers'] ?? null) ? $r['tiers'] : [])->map(fn ($t) => rtrim(rtrim(number_format((float) $t['min'], 4), '0'), '.').'+: ₱'.number_format((float) $t['price'], 2))->implode(' · '),
            default => '',
        };
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
