<?php

namespace App\Modules\Foundation\Services;

use RuntimeException;

/** A ledger posting that breaks a rule. Modules throw subclasses; callers in other modules catch this one. */
class PostingException extends RuntimeException {}
