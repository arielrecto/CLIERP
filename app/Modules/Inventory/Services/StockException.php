<?php

namespace App\Modules\Inventory\Services;

use RuntimeException;

/** A stock movement that breaks a rule: not enough stock, a service item, an inactive warehouse... */
class StockException extends RuntimeException {}
