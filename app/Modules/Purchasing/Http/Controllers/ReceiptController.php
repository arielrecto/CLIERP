<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Contracts\WarehouseDirectory;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Purchasing\Http\Concerns\ReportsRuleBreaks;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\ReceivingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReceiptController extends Controller
{
    use ReportsRuleBreaks, ResolvesCompany;

    public function __construct(private ReceivingService $service) {}

    public function index(): Response
    {
        $company = $this->company();
        $directory = app()->bound(WarehouseDirectory::class) ? app(WarehouseDirectory::class) : null;
        $warehouses = $directory && $directory->enabledFor($company) ? $directory->active($company) : null;
        $names = collect($warehouses ?? [])->pluck('name', 'id');

        $receipts = GoodsReceipt::with(['order.vendor:id,name', 'lines.orderLine.product:id,sku,name'])->orderByDesc('id')->paginate(20);

        return Inertia::render('purchasing/Receipts', [
            'receipts' => $receipts->through(fn (GoodsReceipt $g) => [
                'id' => $g->id, 'number' => $g->number, 'po' => $g->order?->number, 'vendor' => $g->order?->vendor?->name, 'date' => $g->receipt_date->toDateString(),
                'warehouse' => $g->warehouse_id ? ($names[$g->warehouse_id] ?? '—') : null, 'note' => $g->note,
                'lines' => $g->lines->map(fn ($l) => [
                    'sku' => $l->orderLine->product?->sku, 'name' => $l->orderLine->product?->name, 'received' => (string) $l->received_quantity,
                    'accepted' => (string) $l->accepted_quantity, 'rejected' => (string) $l->rejected_quantity, 'reason' => $l->reject_reason,
                    'backordered' => $l->orderLine->outstanding(),
                ]),
            ]),
            'warehouses' => $warehouses,
            'receivable' => PurchaseOrder::with(['vendor:id,name', 'lines.product:id,sku,name', 'lines.unit:id,abbreviation'])
                ->whereIn('status', [PurchaseOrder::APPROVED, PurchaseOrder::PARTIALLY_RECEIVED])->orderBy('number')->get()
                ->map(fn (PurchaseOrder $o) => [
                    'id' => $o->id, 'number' => $o->number, 'vendor' => $o->vendor?->name,
                    'lines' => $o->lines->filter(fn ($l) => bccomp($l->outstanding(), '0', 4) > 0)->values()->map(fn ($l) => [
                        'id' => $l->id, 'sku' => $l->product?->sku, 'name' => $l->product?->name, 'unit' => $l->unit?->abbreviation,
                        'ordered' => (string) $l->quantity, 'outstanding' => $l->outstanding(),
                    ]),
                ])->values(),
            'today' => now($company->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'warehouse_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.line_id' => ['required', 'integer'],
            'lines.*.received' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.accepted' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.reject_reason' => ['nullable', 'string', 'max:255'],
        ]);
        $user = $request->user() instanceof User ? $request->user() : abort(401);
        $gr = $this->guard(fn () => $this->service->receive(
            $this->company(), $order, array_values($data['lines']), CarbonImmutable::parse($data['date']), $data['warehouse_id'] ?? null, $data['note'] ?? null, $user,
        ));
        Toast::success("Recorded {$gr->number}.");

        return back();
    }
}
