<?php

namespace App\Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Services\AttentionFeed;
use App\Modules\Foundation\Services\CurrentCompany;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Collects what each enabled module wants to show; a module that is off, or a permission the user lacks, adds nothing. */
class DashboardController extends Controller
{
    public function __construct(private AttentionFeed $feed, private CurrentCompany $current) {}

    public function __invoke(Request $request): Response
    {
        $company = $this->current->get();
        $user = $request->user();
        $feed = ['kpis' => [], 'attention' => []];
        $timezone = 'Asia/Manila';

        if ($company && $user instanceof User) {
            $timezone = $company->timezone;
            $feed = $this->feed->for($company, $user);
        }

        return Inertia::render('Dashboard', [
            'kpis' => array_slice($feed['kpis'], 0, 8),
            'attention' => array_slice($feed['attention'], 0, 8),
            'today' => now($timezone)->format('l, F j, Y'),
        ]);
    }
}
