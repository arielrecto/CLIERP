<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Inventory\Services\FlowRows;
use Inertia\Inertia;
use Inertia\Response;

/** Every line on its way in (open purchase orders) or out (deliveries holding stock), as a table. */
class FlowController extends Controller
{
    use ResolvesCompany;

    public function incoming(FlowRows $rows): Response
    {
        return Inertia::render('inventory/Flow', ['kind' => 'incoming', 'rows' => $rows->incoming($this->company())]);
    }

    public function outgoing(FlowRows $rows): Response
    {
        return Inertia::render('inventory/Flow', ['kind' => 'outgoing', 'rows' => $rows->outgoing($this->company())]);
    }
}
