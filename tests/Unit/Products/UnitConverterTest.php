<?php

namespace Tests\Unit\Products;

use App\Modules\Products\Services\UnitConverter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class UnitConverterTest extends TestCase
{
    public function test_boxes_to_pieces_is_exact(): void
    {
        $this->assertSame('288', UnitConverter::toBase('12', '24'));
        $this->assertSame('0.3', UnitConverter::toBase('0.1', '3'), 'no float drift');
        $this->assertSame('1.5', UnitConverter::toBase('3', '0.5'));
    }

    public function test_round_trip(): void
    {
        $this->assertSame('12', UnitConverter::fromBase('288', '24'));
        $this->assertSame('0.3333', UnitConverter::fromBase('1', '3'));
    }

    public function test_zero_or_negative_factor_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UnitConverter::toBase('1', '0');
    }
}
