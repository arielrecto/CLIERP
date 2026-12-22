<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Models\PaymentMethod;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Purchasing\Http\Concerns\ReportsRuleBreaks;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\VendorPayment;
use App\Modules\Purchasing\Services\PaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    use ReportsRuleBreaks, ResolvesCompany;

    public function __construct(private PaymentService $service) {}

    public function index(): Response
    {
        $company = $this->company();
        $payments = VendorPayment::with('vendor:id,name')->withCount('allocations')->orderByDesc('id')->paginate(15);
        $owed = PurchaseInvoice::with('vendor:id,name')->where('status', PurchaseInvoice::POSTED)->orderBy('due_date')->get()
            ->filter(fn (PurchaseInvoice $i) => bccomp($i->balance(), '0', 2) > 0);

        return Inertia::render('purchasing/Payments', [
            'payments' => $payments->through(fn (VendorPayment $p) => [
                'id' => $p->id, 'number' => $p->number, 'vendor' => $p->vendor?->name, 'date' => $p->payment_date->toDateString(), 'reference' => $p->reference,
                'amount' => (string) $p->amount, 'invoices' => $p->allocations_count,
            ]),
            'vendors' => $owed->groupBy('vendor_id')->map(fn ($g) => ['id' => $g->first()->vendor_id, 'name' => $g->first()->vendor->name ?? ''])->values()->all(),
            'owed' => $owed->map(fn (PurchaseInvoice $i) => ['id' => $i->id, 'vendor_id' => $i->vendor_id, 'number' => $i->vendor_invoice_no, 'due' => $i->due_date?->toDateString(), 'balance' => $i->balance()])->values()->all(),
            'methods' => PaymentMethod::where('is_active', true)->orderBy('name')->get(['id', 'name', 'account_code'])->all(),
            'today' => now($company->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'vendor_id' => ['required', 'integer'], 'payment_date' => ['required', 'date'], 'payment_method_id' => ['nullable', 'integer'], 'reference' => ['nullable', 'string', 'max:100'],
            'allocations' => ['required', 'array', 'min:1'], 'allocations.*.invoice_id' => ['required', 'integer'], 'allocations.*.amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $company = $this->company();
        $payment = $this->guard(fn () => $this->service->pay($company, $request->user() ?? abort(401), (int) $data['vendor_id'], CarbonImmutable::parse($data['payment_date'], $company->timezone), $data['payment_method_id'] ?? null, $data['reference'] ?? null, $data['allocations']), 'allocations');
        Toast::success("Recorded {$payment->number}.");

        return back();
    }

    public function aging(Request $request): Response
    {
        $company = $this->company();
        $asOf = CarbonImmutable::parse((string) $request->query('as_of', now($company->timezone)->toDateString()), $company->timezone);

        return Inertia::render('purchasing/Aging', ['as_of' => $asOf->toDateString(), 'report' => $this->service->aging($company, $asOf)]);
    }
}
