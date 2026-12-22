<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Sales\Models\CustomerProfile;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Customers are Contacts marked as customers; this tab adds their sales type and credit hold. */
class CustomerController extends Controller
{
    use ResolvesCompany;

    public function index(Request $request): Response
    {
        $type = (string) $request->query('type', '');
        $profiles = CustomerProfile::get()->keyBy('contact_id');
        $open = SalesOrder::toBase()->selectRaw('contact_id, sum(total) as value')->where('company_id', $this->company()->id)->whereIn('status', SalesOrder::OPEN)->groupBy('contact_id')->pluck('value', 'contact_id');
        $rows = [];
        foreach (Contact::with('paymentTerm:id,name')->where(['is_customer' => true])->orderBy('name')->get() as $c) {
            $p = $profiles[$c->id] ?? null;
            $kind = $p->customer_type ?? ($c->is_member ? 'member' : 'trade');
            if ($type !== '' && $kind !== $type) {
                continue;
            }
            $rows[] = [
                'id' => $c->id, 'name' => $c->name, 'type' => $kind, 'terms' => $c->paymentTerm?->name, 'credit_limit' => (string) $c->credit_limit, 'open_orders' => (string) ($open[$c->id] ?? '0'),
                'hold' => (bool) ($p->credit_hold ?? false), 'hold_reason' => $p->hold_reason ?? null, 'active' => $c->is_active, 'phone' => $c->phone, 'email' => $c->email,
            ];
        }

        return Inertia::render('sales/Customers', [
            'filters' => ['type' => $type], 'types' => CustomerProfile::TYPES, 'customers' => $rows,
            'kpis' => ['total' => count($rows), 'on_hold' => count(array_filter($rows, fn (array $r) => $r['hold'])), 'open_orders' => (string) array_sum(array_map('floatval', array_column($rows, 'open_orders')))],
        ]);
    }

    public function update(Request $request, Contact $contact): RedirectResponse
    {
        abort_unless($contact->is_customer, 404);
        $data = $request->validate(['customer_type' => ['required', Rule::in(CustomerProfile::TYPES)], 'credit_hold' => ['required', 'boolean'], 'hold_reason' => ['nullable', 'string', 'max:160']]);
        CustomerProfile::withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $this->company()->id, 'contact_id' => $contact->id],
            ['customer_type' => $data['customer_type'], 'credit_hold' => $data['credit_hold'], 'hold_reason' => $data['credit_hold'] ? ($data['hold_reason'] ?? null) : null],
        );
        Toast::success("Saved {$contact->name}.");

        return back();
    }
}
