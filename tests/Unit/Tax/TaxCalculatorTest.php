<?php

namespace Tests\Unit\Tax;

use App\Modules\Tax\Services\TaxCalculator;
use PHPUnit\Framework\TestCase;

class TaxCalculatorTest extends TestCase
{
    private TaxCalculator $calc;

    protected function setUp(): void
    {
        $this->calc = new TaxCalculator;
    }

    public function test_vat_exclusive_is_inclusive_divided_by_1_12(): void
    {
        $this->assertSame('100.00', $this->calc->exclusiveFromInclusive('112', '12'));
        $this->assertSame(['exclusive' => '100.00', 'tax' => '12.00', 'inclusive' => '112.00'], $this->calc->fromInclusive('112', '12'));
    }

    public function test_exclusive_and_tax_always_add_back_to_the_inclusive_amount(): void
    {
        foreach (['100.00', '0.01', '1234.56', '99999.99', '3.33', '0.00'] as $amount) {
            $r = $this->calc->fromInclusive($amount, '12');
            $this->assertSame($this->calc->round($amount), bcadd($r['exclusive'], $r['tax'], 2), "for {$amount}");
        }
        $this->assertSame(['exclusive' => '89.29', 'tax' => '10.71', 'inclusive' => '100.00'], $this->calc->fromInclusive('100', '12'));
    }

    public function test_from_exclusive(): void
    {
        $this->assertSame(['exclusive' => '1000.00', 'tax' => '120.00', 'inclusive' => '1120.00'], $this->calc->fromExclusive('1000', '12'));
        $this->assertSame('0.06', $this->calc->taxOn('0.50', '12'), 'rounds half-up to the centavo');
    }

    public function test_withholding_is_on_the_exclusive_amount_not_the_gross(): void
    {
        $exclusive = $this->calc->fromInclusive('11200', '12')['exclusive'];

        $this->assertSame('10000.00', $exclusive);
        $this->assertSame('200.00', $this->calc->withholding($exclusive, '2'));
        $this->assertSame('224.00', $this->calc->withholding('11200', '2'), 'the same rate on the gross would over-withhold by 24.00');
    }

    public function test_zero_rate_and_negative_amounts(): void
    {
        $this->assertSame(['exclusive' => '500.00', 'tax' => '0.00', 'inclusive' => '500.00'], $this->calc->fromInclusive('500', '0'));
        $this->assertSame(['exclusive' => '-100.00', 'tax' => '-12.00', 'inclusive' => '-112.00'], $this->calc->fromInclusive('-112', '12'), 'credit notes');
    }

    public function test_other_rates(): void
    {
        $this->assertSame('3.00', $this->calc->taxOn('100', '3'));
        $this->assertSame('95.24', $this->calc->exclusiveFromInclusive('100', '5'));
    }
}
