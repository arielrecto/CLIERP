<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Foundation\Models\Company;

/** What Accounting adds to the Dashboard. */
class DashboardWidgets
{
    public function __construct(private LedgerReport $report) {}

    /** @return array{kpis: list<array{label: string, value: string, note?: string, icon: string, warn?: bool}>, attention: list<array{title: string, detail: string, status: string, href?: string}>} */
    public function for(Company $company, User $user): array
    {
        $cash = bcadd($this->report->balance($company, '11110'), $this->report->balance($company, '11130'), 2);
        $monthStart = now($company->timezone)->startOfMonth()->toDateString();
        $posted = JournalEntry::withoutGlobalScopes()->where('company_id', $company->id)->whereDate('entry_date', '>=', $monthStart)->count();

        return [
            'kpis' => [
                ['label' => 'Cash and bank', 'value' => $this->money($cash), 'note' => 'Accounts 11110 and 11130', 'icon' => 'landmark'],
                ['label' => 'Journals this month', 'value' => (string) $posted, 'note' => 'Posted entries', 'icon' => 'book-open'],
            ],
            'attention' => [],
        ];
    }

    private function money(string $amount): string
    {
        return '₱'.number_format((float) $amount, 2);
    }
}
