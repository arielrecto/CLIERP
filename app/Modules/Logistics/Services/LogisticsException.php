<?php

namespace App\Modules\Logistics\Services;

use App\Modules\Foundation\Services\PostingException;

/** A delivery that breaks a rule: wrong status, not enough stock, no vehicle, vehicle in the workshop... */
class LogisticsException extends PostingException {}
