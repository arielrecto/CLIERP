<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Models\PaymentTerm;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Products\Models\Product;
use App\Modules\Purchasing\Http\Concerns\ReportsRuleBreaks;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Requisition;
use App\Modules\Purchasing\Models\Rfq;
use App\Modules\Purchasing\Models\VendorQuotation;
use App\Modules\Purchasing\Services\RfqService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Requests for quotation and the vendor quotations that answer them (one page: the comparison sits under each RFQ). */
class RfqController extends Controller
{
    use ReportsRuleBreaks, ResolvesCompany;

    public function __construct(private RfqService $service) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $rfqs = Rfq::with(['lines.product:id,sku,name', 'quotations.vendor:id,name', 'quotations.lines'])->orderByDesc('id')->paginate(15)->withQueryString();

        return Inertia::render('purchasing/Rfqs', [
            'rfqs' => $rfqs->through(function (Rfq $r) {
                $lowest = $this->service->lowestId($r);

                return [
                    'id' => $r->id, 'number' => $r->number, 'status' => $r->status, 'reply_by' => $r->reply_by->toDateString(), 'notes' => $r->notes,
                    'requisition_id' => $r->requisition_id, 'purchase_order_id' => $r->purchase_order_id,
                    'lines' => $r->lines->map(fn ($l) => ['id' => $l->id, 'sku' => $l->product?->sku, 'name' => $l->product?->name, 'quantity' => (string) $l->quantity]),
                    'quotations' => $r->quotations->map(fn (VendorQuotation $q) => [
                        'id' => $q->id, 'vendor' => $q->vendor?->name, 'status' => $q->status, 'lead_time_days' => $q->lead_time_days, 'tax_rate' => (string) $q->tax_rate,
                        'payment_term_id' => $q->payment_term_id, 'notes' => $q->notes, 'total' => $q->status === VendorQuotation::INVITED ? null : $this->service->total($r, $q),
                        'lowest' => $lowest === $q->id,
                        'prices' => $q->lines->mapWithKeys(fn ($l) => [$l->rfq_line_id => (string) $l->unit_price]),
                    ]),
                ];
            }),
            'terms' => PaymentTerm::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** A new RFQ opens as the same blank sheet a saved one shows; a shopping-list link can pre-fill the items. */
    public function create(Request $request): Response
    {
        return Inertia::render('purchasing/Rfq', [
            'rfq' => null,
            'terms' => [],
            'vendors' => Contact::where(['is_vendor' => true, 'is_active' => true])->orderBy('name')->get(['id', 'name']),
            'products' => Product::where(['is_active' => true, 'can_buy' => true])->orderBy('sku')->get(['id', 'sku', 'name']),
            'requisitions' => Requisition::where('status', Requisition::APPROVED)->orderByDesc('id')->get(['id', 'number', 'department']),
            'today' => now($this->company()->timezone)->toDateString(),
            'prefill' => $this->prefill((string) $request->query('items', '')),
        ]);
    }

    public function show(Rfq $rfq): Response
    {
        $rfq->load(['lines.product:id,sku,name', 'quotations.vendor:id,name', 'quotations.lines']);
        $lowest = $this->service->lowestId($rfq);
        $lines = [];
        foreach ($rfq->lines as $l) {
            $lines[] = ['id' => $l->id, 'sku' => $l->product?->sku, 'name' => $l->product?->name, 'quantity' => (string) $l->quantity];
        }
        $quotes = [];
        foreach ($rfq->quotations as $q) {
            $prices = [];
            foreach ($q->lines as $ql) {
                $prices[$ql->rfq_line_id] = (string) $ql->unit_price;
            }
            $quotes[] = [
                'id' => $q->id, 'vendor' => $q->vendor?->name, 'vendor_id' => $q->vendor_id, 'status' => $q->status, 'lead_time_days' => $q->lead_time_days, 'tax_rate' => (string) $q->tax_rate,
                'payment_term_id' => $q->payment_term_id, 'notes' => $q->notes, 'total' => $q->status === VendorQuotation::INVITED ? null : $this->service->total($rfq, $q),
                'lowest' => $lowest === $q->id, 'prices' => $prices,
            ];
        }
        $requisition = $rfq->requisition_id ? Requisition::find($rfq->requisition_id) : null;
        $order = $rfq->purchase_order_id ? PurchaseOrder::find($rfq->purchase_order_id) : null;

        return Inertia::render('purchasing/Rfq', [
            'rfq' => [
                'id' => $rfq->id, 'number' => $rfq->number, 'status' => $rfq->status, 'reply_by' => $rfq->reply_by->toDateString(), 'notes' => $rfq->notes,
                'requisition' => $requisition ? ['id' => $requisition->id, 'number' => $requisition->number] : null,
                'order' => $order ? ['id' => $order->id, 'number' => $order->number] : null, 'lines' => $lines, 'quotations' => $quotes,
            ],
            'terms' => PaymentTerm::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Rfq $rfq): RedirectResponse
    {
        $data = $request->validate(['reply_by' => ['required', 'date'], 'notes' => ['nullable', 'string', 'max:255']]);
        $this->guard(fn () => $this->service->update($rfq, $this->user($request), $data), 'status');
        Toast::success("{$rfq->number} saved.");

        return back();
    }

    /**
     * A shopping list handed over by link, e.g. from Inventory's replenishment: "productId:quantity,...".
     *
     * @return list<array{product_id: int, quantity: string}>
     */
    private function prefill(string $items): array
    {
        $out = [];
        foreach (array_slice(explode(',', $items), 0, 50) as $pair) {
            [$id, $qty] = array_pad(explode(':', $pair, 2), 2, '');
            if (ctype_digit($id) && is_numeric($qty) && (float) $qty > 0) {
                $out[(int) $id] = ['product_id' => (int) $id, 'quantity' => (string) $qty];
            }
        }
        $valid = Product::where(['is_active' => true, 'can_buy' => true])->whereIn('id', array_keys($out))->pluck('id')->all();

        return array_values(array_filter($out, fn ($l) => in_array($l['product_id'], $valid, true)));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'requisition_id' => ['nullable', 'integer'], 'reply_by' => ['required', 'date'], 'notes' => ['nullable', 'string', 'max:255'],
            'vendor_ids' => ['required', 'array', 'min:1'], 'vendor_ids.*' => ['integer'],
            'lines' => ['nullable', 'array'], 'lines.*.product_id' => ['required_with:lines', 'integer'], 'lines.*.quantity' => ['required_with:lines', 'numeric', 'gt:0', 'max:999999999'],
        ]);
        $rfq = $this->guard(fn () => $this->service->create($this->company(), $this->user($request), $data), 'vendor_ids');
        Toast::success("Created {$rfq->number}.");

        return to_route('purchasing.rfqs.show', $rfq);
    }

    public function quote(Request $request, Rfq $rfq, VendorQuotation $quotation): RedirectResponse
    {
        $data = $request->validate([
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:3650'], 'payment_term_id' => ['nullable', 'integer'], 'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:255'], 'prices' => ['required', 'array'], 'prices.*' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $this->guard(fn () => $this->service->recordQuotation($rfq, $quotation, $this->user($request), $data), 'prices');
        Toast::success('Quotation recorded.');

        return back();
    }

    public function award(Request $request, Rfq $rfq, VendorQuotation $quotation): RedirectResponse
    {
        $po = $this->guard(fn () => $this->service->award($rfq, $quotation, $this->company(), $this->user($request)), 'award');
        Toast::success("Awarded; created {$po->number} as a draft purchase order.");

        return to_route('purchasing.orders.show', $po);
    }

    public function close(Request $request, Rfq $rfq): RedirectResponse
    {
        $this->guard(fn () => $this->service->close($rfq, $this->user($request)), 'close');
        Toast::success("{$rfq->number} closed.");

        return back();
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
