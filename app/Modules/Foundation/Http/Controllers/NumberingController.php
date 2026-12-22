<?php

namespace App\Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Models\DocumentSequence;
use App\Modules\Foundation\Services\CurrentCompany;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use Inertia\Inertia;
use Inertia\Response;

class NumberingController extends Controller
{
    public function index(CurrentCompany $current, DocumentNumberGenerator $numbers): Response
    {
        $company = $current->get() ?? abort(409, 'Create or select a company first.');
        $year = now($company->timezone)->year;
        $last = DocumentSequence::where(['company_id' => $company->id, 'year' => $year])->pluck('last_number', 'prefix');

        $sequences = [];
        foreach (config('modules.document_prefixes') as $prefix => $label) {
            $sequences[] = [
                'prefix' => $prefix, 'label' => $label, 'last' => (int) ($last[$prefix] ?? 0),
                'next' => $numbers->format($prefix, $year, ($last[$prefix] ?? 0) + 1),
            ];
        }

        return Inertia::render('foundation/Numbering', ['year' => $year, 'sequences' => $sequences]);
    }
}
