<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\JournalDraft;
use App\Modules\Accounting\Services\JournalException;
use App\Modules\Accounting\Services\JournalPoster;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\PeriodLockedException;
use App\Modules\Foundation\Support\Toast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class JournalController extends Controller
{
    use ResolvesCompany;

    public function __construct(private JournalPoster $poster) {}

    public function index(Request $request): Response
    {
        $this->company();
        $q = trim((string) $request->query('q', ''));

        $entries = JournalEntry::with(['lines.account:id,code,name', 'poster:id,name'])
            ->when($q !== '', fn (Builder $w) => $w->where(fn (Builder $x) => $x->where('number', 'like', "%{$q}%")->orWhere('memo', 'like', "%{$q}%")))
            ->orderByDesc('entry_date')->orderByDesc('id')->paginate(20)->withQueryString();

        return Inertia::render('accounting/Journals', [
            'filters' => ['q' => $q],
            'entries' => $entries->through(fn (JournalEntry $e) => [
                'id' => $e->id, 'number' => $e->number, 'date' => $e->entry_date->toDateString(), 'memo' => $e->memo, 'source' => $e->source,
                'posted_by' => $e->poster?->name, 'is_reversal' => $e->reverses_id !== null, 'reversed' => $e->reversed_by_id !== null,
                'total' => $e->lines->reduce(fn (string $sum, $l) => bcadd($sum, (string) $l->debit, 2), '0.00'),
                'lines' => $e->lines->map(fn ($l) => ['account' => "{$l->account?->code} {$l->account?->name}", 'debit' => (string) $l->debit, 'credit' => (string) $l->credit, 'memo' => $l->memo]),
            ]),
            'accounts' => Account::where('is_active', true)->orderBy('code')->get(['code', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'memo' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account' => ['required', 'string'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.memo' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $entry = $this->poster->post($this->company(), new JournalDraft(
                CarbonImmutable::parse($data['date']), $data['memo'], array_values($data['lines']),
            ), $request->user());
        } catch (JournalException|PeriodLockedException $e) {
            throw ValidationException::withMessages(['lines' => $e->getMessage()]);
        }
        Toast::success("Posted {$entry->number}.");

        return back();
    }

    public function reverse(Request $request, JournalEntry $journal): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'date'], 'memo' => ['nullable', 'string', 'max:255']]);

        try {
            $reversal = $this->poster->reverse($journal, CarbonImmutable::parse($data['date']), $request->user(), $data['memo'] ?? null);
        } catch (JournalException|PeriodLockedException $e) {
            throw ValidationException::withMessages(['date' => $e->getMessage()]);
        }
        Toast::success("Reversed with {$reversal->number}.");

        return back();
    }
}
