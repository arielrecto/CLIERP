<?php

namespace App\Modules\Foundation\Services;

use RuntimeException;

/** @internal Thrown inside Deletions to roll back a trial delete. */
final class TrialDelete extends RuntimeException {}
