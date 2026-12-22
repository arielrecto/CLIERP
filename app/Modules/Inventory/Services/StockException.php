<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Foundation\Services\PostingException;

/** A stock movement that breaks a rule: not enough stock, a service item, an inactive warehouse... */
class StockException extends PostingException {}
