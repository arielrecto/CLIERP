<?php

namespace App\Modules\Sales\Services;

use App\Modules\Foundation\Services\PostingException;

/** A sales document that breaks a rule: wrong status, credit hold, over the credit limit, not enough stock... */
class SalesException extends PostingException {}
