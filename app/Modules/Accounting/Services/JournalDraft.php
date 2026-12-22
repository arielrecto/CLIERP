<?php

namespace App\Modules\Accounting\Services;

use Carbon\CarbonImmutable;

/**
 * A journal waiting to be posted. Lines name accounts by code, which is how other modules know them.
 *
 * @phpstan-type Line array{account: string, debit?: numeric-string|int|float|null, credit?: numeric-string|int|float|null, memo?: string|null}
 */
final class JournalDraft
{
    /**
     * @param  list<array{account: string, debit?: string|int|float|null, credit?: string|int|float|null, memo?: string|null}>  $lines
     * @param  string|null  $idempotencyKey  Posting the same key twice returns the first entry instead of a duplicate.
     */
    public function __construct(
        public readonly CarbonImmutable $date,
        public readonly string $memo,
        public readonly array $lines,
        public readonly string $source = 'manual',
        public readonly ?string $idempotencyKey = null,
    ) {}
}
