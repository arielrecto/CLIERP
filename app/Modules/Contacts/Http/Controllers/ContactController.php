<?php

namespace App\Modules\Contacts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Models\ContactAddress;
use App\Modules\Foundation\Contracts\EmployeeDirectory;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Models\PaymentMethod;
use App\Modules\Foundation\Models\PaymentTerm;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    use ResolvesCompany;

    private const ROLES = ['customer', 'vendor', 'member'];

    public function __construct(private ActivityLogger $log, private EmployeeDirectory $employees) {}

    public function index(Request $request): Response
    {
        $this->company();
        $q = trim((string) $request->query('q', ''));
        $role = in_array($request->query('role'), self::ROLES, true) ? (string) $request->query('role') : null;

        $contacts = Contact::with(['addresses', 'parent.addresses', 'paymentTerm:id,name', 'paymentMethod:id,name'])
            ->when($q !== '', fn (Builder $w) => $w->where(fn (Builder $x) => $x->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")->orWhere('tin', 'like', "%{$q}%")))
            ->when($role, fn (Builder $w) => $w->where("is_{$role}", true))
            ->orderBy('name')->paginate(24)->withQueryString();

        $staff = $this->employees->forContacts($this->company(), array_values(array_map(fn (Contact $c) => $c->id, $contacts->items())));

        return Inertia::render('contacts/Contacts', [
            'filters' => ['q' => $q, 'role' => $role],
            'contacts' => $contacts->through(fn (Contact $c) => $this->present($c) + ['employee' => $staff[$c->id] ?? null]),
            'terms' => PaymentTerm::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'methods' => PaymentMethod::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'parents' => Contact::where('kind', 'company')->orderBy('name')->get(['id', 'name']),
            'addressTypes' => ContactAddress::TYPES,
        ]);
    }

    /** A blank contact on the same sheet; Save creates it. */
    public function create(): Response
    {
        $this->company();

        return Inertia::render('contacts/Contact', [
            'contact' => null,
            'terms' => PaymentTerm::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'methods' => PaymentMethod::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'parents' => Contact::where('kind', 'company')->orderBy('name')->get(['id', 'name']),
            'addressTypes' => ContactAddress::TYPES,
        ]);
    }

    /** The contact as a page you edit in place. */
    public function show(Contact $contact): Response
    {
        $company = $this->company();
        $contact->load(['addresses', 'parent.addresses', 'paymentTerm:id,name', 'paymentMethod:id,name', 'children:id,parent_id,name,email,phone']);

        return Inertia::render('contacts/Contact', [
            'contact' => $this->present($contact) + [
                'employee' => $this->employees->forContacts($company, [$contact->id])[$contact->id] ?? null, 'image' => $contact->imageData(),
                'people' => $contact->children->map(fn (Contact $c) => ['id' => $c->id, 'name' => $c->name, 'email' => $c->email, 'phone' => $c->phone])->values()->all(),
            ],
            'terms' => PaymentTerm::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'methods' => PaymentMethod::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'parents' => Contact::where('kind', 'company')->whereKeyNot($contact->id)->orderBy('name')->get(['id', 'name']),
            'addressTypes' => ContactAddress::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $contact = DB::transaction(fn () => $this->persist(new Contact, $this->validated($request)));
        $this->log->log('contact.created', "Created contact {$contact->name}", $contact);
        Toast::success('Contact created.');

        return redirect("/contacts/{$contact->id}");
    }

    public function update(Request $request, Contact $contact): RedirectResponse
    {
        DB::transaction(fn () => $this->persist($contact, $this->validated($request, $contact)));
        $this->log->log('contact.updated', "Updated contact {$contact->name}", $contact);
        Toast::success('Contact saved.');

        return back();
    }

    /** @return array<string, mixed> */
    private function present(Contact $c): array
    {
        $main = $c->addressFor('main');

        return [
            'id' => $c->id, 'name' => $c->name, 'kind' => $c->kind, 'parent_id' => $c->parent_id, 'parent' => $c->parent?->name,
            'email' => $c->email, 'phone' => $c->phone, 'tin' => $c->tin,
            'is_customer' => $c->is_customer, 'is_vendor' => $c->is_vendor, 'is_member' => $c->is_member,
            'payment_term_id' => $c->payment_term_id, 'payment_method_id' => $c->payment_method_id,
            'payment_term' => $c->paymentTerm?->name, 'payment_method' => $c->paymentMethod?->name,
            'credit_limit' => (float) $c->credit_limit, 'withholding_atc' => $c->withholding_atc, 'is_active' => $c->is_active,
            'addresses' => $c->addresses->map->only(['type', 'line1', 'city', 'province', 'postal_code'])->values(),
            'address_summary' => $main ? collect([$main->line1, $main->city, $main->province])->filter()->implode(', ') : null,
            'address_inherited' => $main !== null && $c->addresses->isEmpty(),
        ];
    }

    /** @param array<string, mixed> $data */
    private function persist(Contact $contact, array $data): Contact
    {
        $addresses = $data['addresses'] ?? [];
        unset($data['addresses']);
        $contact->fill($data)->save();

        $contact->addresses()->delete();
        foreach ($addresses as $a) {
            $contact->addresses()->create($a);
        }

        return $contact;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Contact $contact = null): array
    {
        $company = $this->company();
        $own = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $company->id);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'kind' => ['required', Rule::in(Contact::KINDS)],
            'parent_id' => ['nullable', 'integer', $own('contacts')],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'tin' => ['nullable', 'string', 'regex:/^\d{3}-?\d{3}-?\d{3}(-?\d{3,5})?$/'],
            'is_customer' => ['boolean'], 'is_vendor' => ['boolean'], 'is_member' => ['boolean'],
            'payment_term_id' => ['nullable', 'integer', $own('payment_terms')],
            'payment_method_id' => ['nullable', 'integer', $own('payment_methods')],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'withholding_atc' => ['nullable', 'string', 'regex:/^W[CI]\d{3}$/'],
            'is_active' => ['boolean'],
            'addresses' => ['array', 'max:3'],
            'addresses.*.type' => ['required', Rule::in(ContactAddress::TYPES), 'distinct'],
            'addresses.*.line1' => ['required', 'string', 'max:200'],
            'addresses.*.city' => ['nullable', 'string', 'max:100'],
            'addresses.*.province' => ['nullable', 'string', 'max:100'],
            'addresses.*.postal_code' => ['nullable', 'string', 'max:10'],
        ]);

        if (! empty($data['parent_id'])) {
            $parent = Contact::findOrFail((int) $data['parent_id']);
            if ($contact && $parent->id === $contact->id) {
                throw ValidationException::withMessages(['parent_id' => 'A contact cannot belong to itself.']);
            }
            if ($parent->kind !== 'company' || $data['kind'] !== 'person') {
                throw ValidationException::withMessages(['parent_id' => 'Only a person can belong to a company.']);
            }
        }
        if ($contact && $data['kind'] === 'person' && $contact->children()->exists()) {
            throw ValidationException::withMessages(['kind' => 'This contact has people under it, so it must stay a company.']);
        }

        $data['credit_limit'] = (float) ($data['credit_limit'] ?? 0);
        // Credit applies to customers only; the limit must not linger after the role is removed.
        if (empty($data['is_customer'])) {
            $data['credit_limit'] = 0;
        }
        foreach (['is_customer', 'is_vendor', 'is_member'] as $flag) {
            $data[$flag] ??= false;
        }
        $data['is_active'] ??= true;

        return $data;
    }
}
