<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Sales\Http\Concerns\ReportsSalesRuleBreaks;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\QuotationService;
use App\Modules\Sales\Services\SalesTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class QuotationController extends Controller
{
    use ReportsSalesRuleBreaks, ResolvesCompany;

    public function __construct(private QuotationService $service, private SalesFormData $form) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $status = (string) $request->query('status', '');
        $today = now($company->timezone)->toDateString();
        $quotes = Quotation::with(['customer:id,name', 'lines.product.salesUnit:id,abbreviation', 'lines.product.baseUnit:id,abbreviation'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))->orderByDesc('id')->paginate(15)->withQueryString();

        return Inertia::render('sales/Quotations', [
            'filters' => ['status' => $status],
            'quotations' => $quotes->through(fn (Quotation $q) => [
                'id' => $q->id, 'number' => $q->number, 'customer' => $q->customer?->name, 'date' => $q->quote_date->toDateString(), 'valid_until' => $q->valid_until->toDateString(),
                'status' => $q->status === Quotation::SENT && $q->valid_until->toDateString() < $today ? 'expired' : $q->status,
                'subtotal' => (string) $q->subtotal, 'tax' => (string) $q->tax_total, 'total' => (string) $q->total, 'notes' => $q->notes, 'lines' => SalesFormData::lines($q),
            ]),
            'warehouses' => $this->form->for($company)['warehouses'],
        ]);
    }

    /** A new quotation opens as the same blank sheet a saved one shows. */
    public function create(): Response
    {
        $company = $this->company();

        return Inertia::render('sales/Quotation', [
            'quotation' => null,
            ...$this->form->for($company),
            'today' => now($company->timezone)->toDateString(), 'validUntil' => now($company->timezone)->addDays(30)->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'contact_id' => ['required', 'integer'], 'quote_date' => ['required', 'date'], 'valid_until' => ['required', 'date'], 'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'], 'lines.*.product_id' => ['required', 'integer'], 'lines.*.unit_id' => ['nullable', 'integer'], 'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $q = $this->guard(fn () => $this->service->create($this->company(), $this->user($request), $data), 'lines');
        Toast::success("Created {$q->number}.");

        return to_route('sales.quotations.show', $q);
    }

    public function show(Quotation $quotation, SalesTrail $trail): Response
    {
        $company = $this->company();
        $today = now($company->timezone)->toDateString();
        $quotation->load(['customer:id,name', 'lines.product.salesUnit:id,abbreviation', 'lines.product.baseUnit:id,abbreviation']);
        $order = SalesOrder::where('quotation_id', $quotation->id)->first();

        return Inertia::render('sales/Quotation', [
            'quotation' => [
                'id' => $quotation->id, 'number' => $quotation->number, 'customer' => $quotation->customer?->name, 'customer_id' => $quotation->contact_id,
                'date' => $quotation->quote_date->toDateString(), 'valid_until' => $quotation->valid_until->toDateString(),
                'status' => $quotation->status === Quotation::SENT && $quotation->valid_until->toDateString() < $today ? 'expired' : $quotation->status,
                'subtotal' => (string) $quotation->subtotal, 'tax' => (string) $quotation->tax_total, 'total' => (string) $quotation->total, 'notes' => $quotation->notes,
                'lines' => SalesFormData::lines($quotation), 'order' => $order ? ['id' => $order->id, 'number' => $order->number] : null, 'trail' => $trail->forQuotation($quotation),
            ],
            ...$this->formLists($company, $quotation),
        ]);
    }

    /** @return array<string, mixed> */
    private function formLists(Company $company, Quotation $quotation): array
    {
        $form = $this->form->for($company);

        // A draft edits in place, so it needs the same pick-lists as a new quotation.
        return ['warehouses' => $form['warehouses'], ...($quotation->status === Quotation::DRAFT ? ['customers' => $form['customers'], 'products' => $form['products']] : [])];
    }

    public function update(Request $request, Quotation $quotation): RedirectResponse
    {
        $data = $request->validate([
            'contact_id' => ['sometimes', 'integer'], 'quote_date' => ['sometimes', 'date'],
            'valid_until' => ['required', 'date', 'after_or_equal:'.($request->input('quote_date') ?: $quotation->quote_date->toDateString())], 'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['sometimes', 'array', 'min:1'], 'lines.*.product_id' => ['required', 'integer'], 'lines.*.unit_id' => ['nullable', 'integer'], 'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $this->guard(fn () => $this->service->update($quotation, $data), isset($data['lines']) ? 'lines' : 'status');
        Toast::success("{$quotation->number} saved.");

        return back();
    }

    public function send(Quotation $quotation): RedirectResponse
    {
        $this->guard(fn () => $this->service->send($quotation));
        Toast::success("{$quotation->number} marked as sent.");

        return back();
    }

    public function accept(Quotation $quotation): RedirectResponse
    {
        $this->guard(fn () => $this->service->accept($quotation));
        Toast::success("{$quotation->number} accepted.");

        return back();
    }

    public function decline(Quotation $quotation): RedirectResponse
    {
        $this->guard(fn () => $this->service->decline($quotation));
        Toast::success("{$quotation->number} declined.");

        return back();
    }

    public function convert(Request $request, Quotation $quotation): RedirectResponse
    {
        $data = $request->validate(['warehouse_id' => ['nullable', 'integer']]);
        $order = $this->guard(fn () => $this->service->convert($this->company(), $this->user($request), $quotation, isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null));
        Toast::success("{$quotation->number} became {$order->number}. Approve it to set the stock aside.");

        return to_route('sales.orders.show', $order);
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
