<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Contracts\WarehouseDirectory;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Purchasing\Http\Concerns\ReportsRuleBreaks;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\VendorReturn;
use App\Modules\Purchasing\Services\ReturnService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class ReturnController extends Controller
{
    use ReportsRuleBreaks, ResolvesCompany;

    public function __construct(private ReturnService $service) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $directory = app()->bound(WarehouseDirectory::class) ? app(WarehouseDirectory::class) : null;
        $warehouses = $directory && $directory->enabledFor($company) ? $directory->active($company) : null;
        $names = collect($warehouses ?? [])->pluck('name', 'id');

        $returns = VendorReturn::with(['vendor:id,name', 'order:id,number', 'lines.orderLine.product:id,sku,name'])->orderByDesc('id')->paginate(20)->withQueryString();

        return Inertia::render('purchasing/Returns', [
            'returns' => $returns->through(fn (VendorReturn $r) => [
                'id' => $r->id, 'number' => $r->number, 'vendor' => $r->vendor?->name, 'order' => $r->order->number, 'date' => $r->return_date->toDateString(),
                'reason' => $r->reason, 'status' => $r->status, 'amount' => (string) $r->amount, 'vat' => (string) $r->vat, 'debit_memo' => $r->debit_memo_number,
                'warehouse' => $r->warehouse_id ? ($names[$r->warehouse_id] ?? null) : null, 'decision_note' => $r->decision_note,
                'lines' => $r->lines->map(fn ($l) => ['sku' => $l->orderLine->product?->sku, 'name' => $l->orderLine->product?->name, 'quantity' => (string) $l->quantity]),
            ]),
            'returnable' => $this->returnable(),
        ]);
    }

    /** A new return opens as the same sheet a saved one shows; ?order= picks the purchase order up front. */
    public function create(Request $request): Response
    {
        $company = $this->company();
        $directory = app()->bound(WarehouseDirectory::class) ? app(WarehouseDirectory::class) : null;

        return Inertia::render('purchasing/VendorReturn', [
            'vendorReturn' => null,
            'returnable' => $this->returnable(),
            'warehouses' => $directory && $directory->enabledFor($company) ? $directory->active($company) : null,
            'today' => now($company->timezone)->toDateString(),
            'order_id' => (string) $request->query('order', ''),
        ]);
    }

    /**
     * Orders with accepted goods that could go back, each with only the lines that have something accepted.
     *
     * @return Collection<int, array{id: int, number: string, vendor: string|null, lines: Collection<int, array{id: int, sku: string|null, name: string|null, accepted: string}>}>
     */
    private function returnable(): Collection
    {
        return PurchaseOrder::with(['vendor:id,name', 'lines.product:id,sku,name'])->whereIn('status', [PurchaseOrder::PARTIALLY_RECEIVED, PurchaseOrder::RECEIVED])->orderByDesc('id')->get()->map(fn (PurchaseOrder $o) => [
            'id' => $o->id, 'number' => $o->number, 'vendor' => $o->vendor?->name,
            'lines' => $o->lines->filter(fn ($l) => bccomp((string) $l->accepted_quantity, '0', 4) > 0)->map(fn ($l) => ['id' => $l->id, 'sku' => $l->product?->sku, 'name' => $l->product?->name, 'accepted' => (string) $l->accepted_quantity])->values(),
        ])->filter(fn ($o) => $o['lines']->isNotEmpty())->values();
    }

    public function show(VendorReturn $return): Response
    {
        $company = $this->company();
        $directory = app()->bound(WarehouseDirectory::class) ? app(WarehouseDirectory::class) : null;
        $names = collect($directory && $directory->enabledFor($company) ? $directory->active($company) : [])->pluck('name', 'id');
        $return->load(['vendor:id,name', 'order:id,number', 'lines.orderLine.product:id,sku,name']);
        $lines = [];
        foreach ($return->lines as $l) {
            $lines[] = ['sku' => $l->orderLine->product?->sku, 'name' => $l->orderLine->product?->name, 'quantity' => (string) $l->quantity];
        }

        return Inertia::render('purchasing/VendorReturn', [
            'vendorReturn' => [
                'id' => $return->id, 'number' => $return->number, 'vendor' => $return->vendor?->name, 'vendor_id' => $return->vendor_id,
                'order' => ['id' => $return->order->id, 'number' => $return->order->number], 'date' => $return->return_date->toDateString(), 'reason' => $return->reason,
                'status' => $return->status, 'amount' => (string) $return->amount, 'vat' => (string) $return->vat, 'debit_memo' => $return->debit_memo_number, 'journal' => $return->journal_number,
                'warehouse' => $return->warehouse_id ? ($names[$return->warehouse_id] ?? null) : null, 'decision_note' => $return->decision_note, 'lines' => $lines,
            ],
        ]);
    }

    public function store(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $company = $this->company();
        $data = $request->validate([
            'date' => ['required', 'date'], 'reason' => ['required', 'string', 'max:255'], 'warehouse_id' => ['nullable', 'integer'],
            'lines' => ['required', 'array', 'min:1'], 'lines.*.line_id' => ['required', 'integer'], 'lines.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $ret = $this->guard(fn () => $this->service->request($company, $order, $data['lines'], CarbonImmutable::parse($data['date'], $company->timezone), $data['reason'], $data['warehouse_id'] ?? null, $this->user($request)));
        Toast::success("Requested {$ret->number}. It needs approval before stock and the ledger change.");

        return to_route('purchasing.returns.show', $ret);
    }

    public function approve(Request $request, VendorReturn $return): RedirectResponse
    {
        $this->guard(fn () => $this->service->approve($return, $this->company(), $this->user($request), $request->input('note')), 'return');
        $return->refresh();
        Toast::success("Approved {$return->number}".($return->debit_memo_number ? "; debit memo {$return->debit_memo_number}." : '.'));

        return back();
    }

    public function reject(Request $request, VendorReturn $return): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);
        $this->guard(fn () => $this->service->reject($return, $this->user($request), $data['note']), 'return');
        Toast::success("Rejected {$return->number}.");

        return back();
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
