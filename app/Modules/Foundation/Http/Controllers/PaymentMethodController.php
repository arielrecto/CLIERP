<?php

namespace App\Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Models\PaymentMethod;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PaymentMethodController extends Controller
{
    use ResolvesCompany;

    public function __construct(private ActivityLogger $log) {}

    public function index(): Response
    {
        $this->company();

        return Inertia::render('foundation/PaymentMethods', [
            'methods' => PaymentMethod::orderBy('name')->get(['id', 'name', 'direction', 'account_code', 'is_active']),
            'directions' => PaymentMethod::DIRECTIONS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $method = PaymentMethod::create($this->validated($request));
        $this->log->log('payment_method.created', "Created payment method {$method->name}", $method);
        Toast::success('Payment method created.');

        return back();
    }

    public function update(Request $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        $paymentMethod->update($this->validated($request, $paymentMethod));
        $this->log->log('payment_method.updated', "Updated payment method {$paymentMethod->name}", $paymentMethod);
        Toast::success('Payment method saved.');

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?PaymentMethod $method = null): array
    {
        $company = $this->company();

        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('payment_methods', 'name')->where('company_id', $company->id)->ignore($method)],
            'direction' => ['required', Rule::in(PaymentMethod::DIRECTIONS)],
            'account_code' => ['nullable', 'string', 'regex:/^\d{4,10}$/'],
            'is_active' => ['boolean'],
        ]);
    }
}
