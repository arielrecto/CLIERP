<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Products\Models\Product;
use App\Modules\Purchasing\Http\Concerns\ReportsRuleBreaks;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Requisition;
use App\Modules\Purchasing\Services\ApprovalPolicy;
use App\Modules\Purchasing\Services\PurchaseTrail;
use App\Modules\Purchasing\Services\RequisitionDepartments;
use App\Modules\Purchasing\Services\RequisitionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RequisitionController extends Controller
{
    use ReportsRuleBreaks, ResolvesCompany;

    public function __construct(private RequisitionService $service, private ApprovalPolicy $policy, private RequisitionDepartments $departments) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $status = in_array($request->query('status'), [Requisition::DRAFT, Requisition::PENDING, Requisition::APPROVED, Requisition::REJECTED, Requisition::CONVERTED], true) ? (string) $request->query('status') : null;
        $user = $request->user();

        $list = Requisition::with(['lines.product:id,sku,name'])->when($status, fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')->paginate(20)->withQueryString();

        return Inertia::render('purchasing/Requisitions', [
            'filters' => ['status' => $status],
            'requisitions' => $list->through(fn (Requisition $r) => [
                'id' => $r->id, 'number' => $r->number, 'department' => $r->department, 'need_by' => $r->need_by?->toDateString(), 'status' => $r->status,
                'total' => (string) $r->total, 'notes' => $r->notes, 'decision_note' => $r->decision_note,
                'approver' => $this->policy->requiredRule($company, (string) $r->total)?->label,
                'can_decide' => $r->status === Requisition::PENDING && $user !== null && $this->policy->canApprove($user, $company, (string) $r->total),
                'lines' => $r->lines->map(fn ($l) => ['sku' => $l->product?->sku, 'name' => $l->product?->name, 'quantity' => (string) $l->quantity, 'unit_price' => (string) $l->unit_price]),
            ]),
            'vendors' => Contact::where(['is_vendor' => true, 'is_active' => true])->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** A new requisition opens as the same blank sheet a saved one shows. */
    public function create(): Response
    {
        return Inertia::render('purchasing/Requisition', [
            'requisition' => null,
            'vendors' => [],
            'products' => Product::purchaseChoices(),
            'departments' => $this->departments->choices($this->company()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'department_id' => ['nullable', 'integer'],
            'department' => ['nullable', 'string', 'max:80'],
            'need_by' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer'], 'lines.*.unit_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $data = [...$data, ...$this->departments->resolve($this->company(), $data)];
        $pr = $this->guard(fn () => $this->service->create($this->company(), $this->user($request), $data));
        Toast::success("Created {$pr->number}.");

        return to_route('purchasing.requisitions.show', $pr);
    }

    public function show(Request $request, Requisition $requisition, PurchaseTrail $trail): Response
    {
        $company = $this->company();
        $user = $request->user() ?? abort(401);
        $requisition->load('lines.product:id,sku,name', 'lines.unit:id,abbreviation');
        $total = (string) $requisition->total;
        $lines = [];
        foreach ($requisition->lines as $l) {
            $lines[] = ['product_id' => $l->product_id, 'sku' => $l->product?->sku, 'name' => $l->product?->name, 'unit_id' => $l->unit_id, 'unit' => $l->unit?->abbreviation, 'quantity' => (string) $l->quantity, 'unit_price' => (string) $l->unit_price];
        }
        $order = PurchaseOrder::where('requisition_id', $requisition->id)->first();

        return Inertia::render('purchasing/Requisition', [
            'requisition' => [
                'id' => $requisition->id, 'number' => $requisition->number, 'department' => $requisition->department, 'department_id' => $requisition->department_id, 'need_by' => $requisition->need_by?->toDateString(),
                'status' => $requisition->status, 'total' => $total, 'notes' => $requisition->notes, 'decision_note' => $requisition->decision_note,
                'approver' => $this->policy->requiredRule($company, $total)?->label,
                'can_decide' => $requisition->status === Requisition::PENDING && $this->policy->canApprove($user, $company, $total),
                'lines' => $lines, 'order' => $order ? ['id' => $order->id, 'number' => $order->number] : null, 'trail' => $trail->forRequisition($requisition),
            ],
            'vendors' => Contact::where(['is_vendor' => true, 'is_active' => true])->orderBy('name')->get(['id', 'name']),
            ...($requisition->status === Requisition::DRAFT ? ['products' => Product::purchaseChoices(), 'departments' => $this->departments->choices($company, $requisition)] : []),
        ]);
    }

    public function update(Request $request, Requisition $requisition): RedirectResponse
    {
        $data = $request->validate([
            'department_id' => ['nullable', 'integer'], 'department' => ['nullable', 'string', 'max:80'], 'need_by' => ['nullable', 'date'], 'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['sometimes', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer'], 'lines.*.unit_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $data = [...$data, ...$this->departments->resolve(Company::findOrFail($requisition->company_id), $data, $requisition)];
        $this->guard(fn () => $this->service->update($requisition, $this->user($request), $data), isset($data['lines']) ? 'lines' : 'status');
        Toast::success("{$requisition->number} saved.");

        return back();
    }

    public function submit(Request $request, Requisition $requisition): RedirectResponse
    {
        $this->guard(fn () => $this->service->submit($requisition, $this->user($request)), 'status');
        Toast::success("{$requisition->number} submitted for approval.");

        return back();
    }

    public function approve(Request $request, Requisition $requisition): RedirectResponse
    {
        $this->guard(fn () => $this->service->approve($requisition, $this->company(), $this->user($request), $request->string('note')->toString() ?: null), 'status');
        Toast::success("{$requisition->number} approved.");

        return back();
    }

    public function reject(Request $request, Requisition $requisition): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);
        $this->guard(fn () => $this->service->reject($requisition, $this->company(), $this->user($request), $data['note']), 'status');
        Toast::success("{$requisition->number} rejected.");

        return back();
    }

    public function convert(Request $request, Requisition $requisition): RedirectResponse
    {
        $data = $request->validate(['vendor_id' => ['required', 'integer']]);
        $po = $this->guard(fn () => $this->service->convert($requisition, $this->company(), $this->user($request), (int) $data['vendor_id']), 'vendor_id');
        Toast::success("{$requisition->number} became {$po->number}.");

        return to_route('purchasing.orders.show', $po);
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
