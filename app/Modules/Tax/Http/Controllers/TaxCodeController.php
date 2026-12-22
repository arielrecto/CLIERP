<?php

namespace App\Modules\Tax\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\Account;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Tax\Models\TaxCode;
use App\Modules\Tax\Services\TaxCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TaxCodeController extends Controller
{
    use ResolvesCompany;

    public function __construct(private ActivityLogger $log) {}

    public function index(): Response
    {
        $this->company();

        return Inertia::render('tax/TaxCodes', [
            'codes' => TaxCode::orderBy('kind')->orderBy('code')->get()->map(fn (TaxCode $c) => [
                'id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'kind' => $c->kind, 'rate' => (float) $c->rate,
                'atc' => $c->atc, 'applies_to' => $c->applies_to, 'account_code' => $c->account_code, 'is_active' => $c->is_active,
            ]),
            'kinds' => TaxCode::KINDS,
            'appliesTo' => TaxCode::APPLIES_TO,
            'accounts' => Account::where('is_active', true)->orderBy('code')->get(['code', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $code = TaxCode::create($this->validated($request));
        $this->log->log('tax_code.created', "Created tax code {$code->code}", $code);
        Toast::success('Tax code created.');

        return back();
    }

    public function update(Request $request, TaxCode $taxCode): RedirectResponse
    {
        $taxCode->update($this->validated($request, $taxCode));
        $this->log->log('tax_code.updated', "Updated tax code {$taxCode->code}", $taxCode);
        Toast::success('Tax code saved.');

        return back();
    }

    /** The VAT calculator on the tax page: the server owns the rule, the page only displays the result. */
    public function calculate(Request $request, TaxCalculator $calc): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'basis' => ['required', Rule::in(['inclusive', 'exclusive'])],
            'ewt_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $amount = number_format((float) $data['amount'], 2, '.', '');
        $rate = number_format((float) $data['rate'], 4, '.', '');

        $result = $data['basis'] === 'inclusive' ? $calc->fromInclusive($amount, $rate) : $calc->fromExclusive($amount, $rate);
        if (isset($data['ewt_rate'])) {
            $result['withholding'] = $calc->withholding($result['exclusive'], number_format((float) $data['ewt_rate'], 4, '.', ''));
        }

        return response()->json($result);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?TaxCode $taxCode = null): array
    {
        $company = $this->company();
        // Codes are stored upper-case, so uniqueness must be checked on the upper-cased value.
        $request->merge(['code' => strtoupper((string) $request->input('code'))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('tax_codes', 'code')->where('company_id', $company->id)->ignore($taxCode)],
            'name' => ['required', 'string', 'max:160'],
            'kind' => ['required', Rule::in(TaxCode::KINDS)],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'atc' => ['nullable', 'string', 'regex:/^W[CI]\d{3}$/'],
            'applies_to' => ['required', Rule::in(TaxCode::APPLIES_TO)],
            'account_code' => ['nullable', 'string', Rule::exists('accounts', 'code')->where('company_id', $company->id)],
            'is_active' => ['boolean'],
        ]);

        $kind = $data['kind'];
        $rate = (float) ($data['rate'] ?? 0);
        $flat = in_array($kind, ['zero_rated', 'exempt'], true);

        if ($flat) {
            $rate = 0;
        } elseif ($rate <= 0) {
            throw ValidationException::withMessages(['rate' => 'Enter a rate above 0.']);
        }
        if ($kind === 'ewt' && empty($data['atc'])) {
            throw ValidationException::withMessages(['atc' => 'Withholding codes need an ATC, for example WC010.']);
        }
        if ($kind === 'ewt' && $data['applies_to'] === 'sales') {
            throw ValidationException::withMessages(['applies_to' => 'Expanded withholding is deducted on purchases (or both).']);
        }

        return [
            'code' => $data['code'], 'name' => $data['name'], 'kind' => $kind, 'rate' => $rate,
            'atc' => $kind === 'ewt' ? $data['atc'] : null, 'applies_to' => $data['applies_to'],
            'account_code' => $data['account_code'] ?? null, 'is_active' => $data['is_active'] ?? true,
        ];
    }
}
