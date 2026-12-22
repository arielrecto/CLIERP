<?php

namespace App\Modules\Tax\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\TaxableEntry;
use App\Modules\Tax\Services\TaxReports;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    use ResolvesCompany;

    public const TABS = ['vat', 'sales', 'purchases', '2307'];

    public function __construct(private TaxReports $reports) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'vat';
        $now = CarbonImmutable::now($company->timezone);
        $from = $this->date($request->query('from')) ?? $now->startOfQuarter();
        $to = $this->date($request->query('to')) ?? $now->endOfQuarter()->startOfDay();

        return Inertia::render('tax/Reports', [
            'tab' => $tab, 'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'vat' => $tab === 'vat' ? $this->reports->vatReturn($company, $from, $to) : null,
            'list' => in_array($tab, ['sales', 'purchases'], true) ? $this->reports->list($company, $tab === 'sales' ? TaxableEntry::SALES : TaxableEntry::PURCHASES, $from, $to) : null,
            'certificates' => $tab === '2307' ? $this->reports->certificates($company, $from, $to) : null,
        ]);
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? CarbonImmutable::parse($value) : null;
    }
}
