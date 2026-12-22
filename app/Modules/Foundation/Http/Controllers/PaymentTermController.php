<?php

namespace App\Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Models\PaymentTerm;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PaymentTermController extends Controller
{
    use ResolvesCompany;

    public function __construct(private ActivityLogger $log) {}

    public function index(): Response
    {
        $this->company();

        return Inertia::render('foundation/PaymentTerms', [
            'terms' => PaymentTerm::orderBy('name')->get()->map(fn (PaymentTerm $t) => [
                'id' => $t->id, 'name' => $t->name, 'type' => $t->type, 'days' => $t->days,
                'discount_percent' => (float) $t->discount_percent, 'discount_days' => $t->discount_days,
                'down_payment_percent' => (float) $t->down_payment_percent, 'is_active' => $t->is_active,
            ]),
            'types' => PaymentTerm::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $term = PaymentTerm::create($this->validated($request));
        $this->log->log('payment_term.created', "Created payment term {$term->name}", $term);
        Toast::success('Payment term created.');

        return back();
    }

    public function update(Request $request, PaymentTerm $paymentTerm): RedirectResponse
    {
        $paymentTerm->update($this->validated($request, $paymentTerm));
        $this->log->log('payment_term.updated', "Updated payment term {$paymentTerm->name}", $paymentTerm);
        Toast::success('Payment term saved.');

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?PaymentTerm $term = null): array
    {
        $company = $this->company();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('payment_terms', 'name')->where('company_id', $company->id)->ignore($term)],
            'type' => ['required', Rule::in(PaymentTerm::TYPES)],
            'days' => ['nullable', 'integer', 'between:0,365'],
            'discount_percent' => ['nullable', 'numeric', 'between:0,100'],
            'discount_days' => ['nullable', 'integer', 'between:0,365'],
            'down_payment_percent' => ['nullable', 'numeric', 'between:0,100'],
            'is_active' => ['boolean'],
        ]);

        $net = $data['type'] === 'net';
        $down = $data['type'] === 'down_payment';
        if ($net && (int) ($data['days'] ?? 0) < 1) {
            throw ValidationException::withMessages(['days' => 'A net term needs at least 1 day.']);
        }
        if ($down && ((float) ($data['down_payment_percent'] ?? 0) <= 0 || (float) $data['down_payment_percent'] >= 100)) {
            throw ValidationException::withMessages(['down_payment_percent' => 'Enter a down payment between 0 and 100 percent.']);
        }
        if ($net && (float) ($data['discount_percent'] ?? 0) > 0 && (int) ($data['discount_days'] ?? 0) < 1) {
            throw ValidationException::withMessages(['discount_days' => 'Say within how many days the discount applies.']);
        }
        if ($net && (int) ($data['discount_days'] ?? 0) > (int) $data['days']) {
            throw ValidationException::withMessages(['discount_days' => 'The discount window cannot be longer than the term.']);
        }

        // Fields that do not belong to the chosen type are cleared, so stale values never apply.
        return [
            'name' => $data['name'], 'type' => $data['type'],
            'days' => $net ? (int) $data['days'] : 0,
            'discount_percent' => $net ? (float) ($data['discount_percent'] ?? 0) : 0,
            'discount_days' => $net ? (int) ($data['discount_days'] ?? 0) : 0,
            'down_payment_percent' => $down ? (float) $data['down_payment_percent'] : 0,
            'is_active' => $data['is_active'] ?? true,
        ];
    }
}
