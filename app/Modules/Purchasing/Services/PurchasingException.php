<?php

namespace App\Modules\Purchasing\Services;

use App\Modules\Foundation\Services\PostingException;

/** A purchasing document that breaks a rule: wrong status, over-receipt, unapproved, unknown vendor... */
class PurchasingException extends PostingException {}
