<?php

namespace Tests\Unit\Foundation;

use App\Modules\Foundation\Services\DocumentNumberGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class DocumentNumberGeneratorTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    public function test_numbers_follow_prefix_year_sequence_format(): void
    {
        $gen = app(DocumentNumberGenerator::class);
        $company = $this->makeCompany();
        $date = CarbonImmutable::create(2026, 5, 1);

        $this->assertSame('PO-2026-0001', $gen->next($company, 'PO', $date));
        $this->assertSame('PO-2026-0002', $gen->next($company, 'po', $date));
        $this->assertSame('PO-2026-0003', $gen->next($company, 'PO', $date));
    }

    public function test_counters_are_separate_per_prefix_year_and_company(): void
    {
        $gen = app(DocumentNumberGenerator::class);
        $a = $this->makeCompany('A');
        $b = $this->makeCompany('B');
        $y26 = CarbonImmutable::create(2026, 1, 1);
        $y27 = CarbonImmutable::create(2027, 1, 1);

        $gen->next($a, 'PO', $y26);
        $gen->next($a, 'PO', $y26);

        $this->assertSame('SO-2026-0001', $gen->next($a, 'SO', $y26));
        $this->assertSame('PO-2027-0001', $gen->next($a, 'PO', $y27));
        $this->assertSame('PO-2026-0001', $gen->next($b, 'PO', $y26));
    }

    public function test_unknown_prefix_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(DocumentNumberGenerator::class)->next($this->makeCompany(), 'ZZ');
    }

    public function test_large_numbers_are_not_truncated(): void
    {
        $this->assertSame('SI-2026-12345', app(DocumentNumberGenerator::class)->format('SI', 2026, 12345));
    }
}
