<?php

namespace App\Modules\Tax\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Tax\Models\TaxFiling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FilingController extends Controller
{
    use ResolvesCompany;

    public function __construct(private ActivityLogger $log) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $status = (string) $request->query('status', '');
        $today = now($company->timezone)->startOfDay();

        return Inertia::render('tax/Filings', [
            'filters' => ['status' => $status], 'forms' => TaxFiling::FORMS, 'statuses' => TaxFiling::STATUSES, 'today' => $today->toDateString(),
            'filings' => TaxFiling::query()->when(in_array($status, TaxFiling::STATUSES, true), fn ($q) => $q->where('status', $status))->orderByRaw('due_date is null')->orderBy('due_date')->orderByDesc('id')->get()->map(fn (TaxFiling $f) => [
                'id' => $f->id, 'form' => $f->form, 'from' => $f->period_start->toDateString(), 'to' => $f->period_end->toDateString(), 'due' => $f->due_date?->toDateString(),
                'status' => $f->status, 'amount' => $f->amount, 'reference' => $f->reference, 'filed_on' => $f->filed_on?->toDateString(), 'notes' => $f->notes,
                'next' => TaxFiling::NEXT[$f->status] ?? [], 'overdue' => $f->due_date !== null && $f->due_date->lt($today) && ! in_array($f->status, ['filed', 'paid'], true),
            ])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'form' => ['required', Rule::in(TaxFiling::FORMS)], 'period_start' => ['required', 'date'], 'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'due_date' => ['nullable', 'date'], 'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $filing = TaxFiling::create($data + ['status' => 'draft', 'created_by' => $request->user()?->id]);
        $this->log->log('tax_filing.created', "Tracking {$filing->form} for {$filing->period_start->toDateString()} to {$filing->period_end->toDateString()}", $filing);
        Toast::success("Added {$filing->form}.");

        return back();
    }

    public function move(Request $request, TaxFiling $filing): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(TaxFiling::STATUSES)], 'reference' => ['nullable', 'string', 'max:100'], 'filed_on' => ['nullable', 'date'], 'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999']]);
        if (! in_array($data['status'], TaxFiling::NEXT[$filing->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => "A {$filing->status} filing cannot become {$data['status']}."]);
        }
        if ($data['status'] === 'filed' && empty($data['reference'])) {
            throw ValidationException::withMessages(['reference' => 'Enter the BIR reference or confirmation number.']);
        }
        $filing->update(array_filter(['status' => $data['status'], 'reference' => $data['reference'] ?? null, 'amount' => $data['amount'] ?? null, 'filed_on' => $data['status'] === 'filed' ? ($data['filed_on'] ?? now()->toDateString()) : null], fn ($v) => $v !== null));
        $this->log->log('tax_filing.moved', "{$filing->form} is now {$filing->status}", $filing);
        Toast::success("{$filing->form} is now {$filing->status}.");

        return back();
    }
}
