<?php

namespace App\Modules\Logistics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Logistics\Services\ScheduleBoard;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ScheduleController extends Controller
{
    use ResolvesCompany;

    public function __invoke(Request $request, ScheduleBoard $board): Response
    {
        $company = $this->company();
        $monday = $board->monday($company, $request->query('week') ? (string) $request->query('week') : null);

        return Inertia::render('logistics/Schedule', [
            'week' => $monday->toDateString(), 'previous' => $monday->subWeek()->toDateString(), 'next' => $monday->addWeek()->toDateString(),
            'board' => $board->week($company, $monday),
        ]);
    }
}
