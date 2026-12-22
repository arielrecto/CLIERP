<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Foundation\Services\PostingException;

/** A journal that breaks a posting rule (unbalanced, unknown account, already reversed...). */
class JournalException extends PostingException {}
