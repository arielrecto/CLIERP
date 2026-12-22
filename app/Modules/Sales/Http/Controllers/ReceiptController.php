<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Models\PaymentMethod;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Sales\Http\Concerns\ReportsSalesRuleBreaks;
use App\Modules\Sales\Models\Receipt;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\AgingReport;
use App\Modules\Sales\Services\ReceiptService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReceiptController extends Controller
{
    use ReportsSalesRuleBreaks, ResolvesCompany;

    public function __construct(private ReceiptService $service, private AgingReport $aging) {}

    public function index(): Response
    {
        $company = $this->company();
        $receipts = Receipt::with(['customer:id,name', 'allocations'])->orderByDesc('id')->paginate(15);
        $owing = SalesInvoice::with('customer:id,name')->where('status', SalesInvoice::POSTED)->orderBy('due_date')->get()
            ->filter(fn (SalesInvoice $i) => bccomp($i->balance(), '0', 2) > 0);

        return Inertia::render('sales/Receipts', [
            'receipts' => $receipts->through(fn (Receipt $r) => [
                'id' => $r->id, 'number' => $r->number, 'customer' => $r->customer?->name, 'date' => $r->receipt_date->toDateString(), 'status' => $r->status,
                'reference' => $r->reference, 'amount' => (string) $r->amount, 'invoices' => $r->allocations->count(),
            ]),
            'customers' => $owing->groupBy('contact_id')->map(fn ($g) => ['id' => $g->first()->contact_id, 'name' => $g->first()->customer->name ?? ''])->values()->all(),
            'owing' => $owing->map(fn (SalesInvoice $i) => ['id' => $i->id, 'contact_id' => $i->contact_id, 'number' => $i->number, 'due' => $i->due_date->toDateString(), 'balance' => $i->balance()])->values()->all(),
            'methods' => PaymentMethod::where('is_active', true)->whereIn('direction', PaymentMethod::DIRECTIONS)->orderBy('name')->get(['id', 'name', 'account_code'])->all(),
            'today' => now($company->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'contact_id' => ['required', 'integer'], 'receipt_date' => ['required', 'date'], 'payment_method_id' => ['nullable', 'integer'], 'reference' => ['nullable', 'string', 'max:100'],
            'allocations' => ['required', 'array', 'min:1'], 'allocations.*.invoice_id' => ['required', 'integer'], 'allocations.*.amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $company = $this->company();
        $receipt = $this->guard(fn () => $this->service->record($company, $this->user($request), (int) $data['contact_id'], CarbonImmutable::parse($data['receipt_date'], $company->timezone), $data['payment_method_id'] ?? null, $data['reference'] ?? null, $data['allocations']), 'allocations');
        Toast::success("Recorded {$receipt->number}.");

        return back();
    }

    public function deposit(Request $request, Receipt $receipt): RedirectResponse
    {
        $data = $request->validate(['bank_account' => ['required', 'regex:/^\d{5}$/'], 'deposit_date' => ['required', 'date']]);
        $company = $this->company();
        $this->guard(fn () => $this->service->deposit($company, $this->user($request), $receipt, $data['bank_account'], CarbonImmutable::parse($data['deposit_date'], $company->timezone)), 'bank_account');
        Toast::success("Deposited {$receipt->number}.");

        return back();
    }

    public function aging(Request $request): Response
    {
        $company = $this->company();
        $asOf = CarbonImmutable::parse((string) $request->query('as_of', now($company->timezone)->toDateString()), $company->timezone);

        return Inertia::render('sales/Aging', ['as_of' => $asOf->toDateString(), 'report' => $this->aging->forCompany($company, $asOf)]);
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
