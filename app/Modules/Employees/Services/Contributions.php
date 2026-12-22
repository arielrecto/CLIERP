<?php

namespace App\Modules\Employees\Services;

/**
 * Estimates of the employee's monthly share of SSS, PhilHealth and Pag-IBIG, shown on the payroll tab.
 * The rates and ceilings change by law, so they live here in one place. They are a guide, not a payslip.
 */
class Contributions
{
    private const SSS_RATE = '0.05';

    private const SSS_CEILING = '35000';

    private const SSS_FLOOR = '5000';

    private const PHILHEALTH_RATE = '0.025';

    private const PHILHEALTH_FLOOR = '10000';

    private const PHILHEALTH_CEILING = '100000';

    private const PAGIBIG_RATE = '0.02';

    private const PAGIBIG_CEILING = '10000';

    /** @return array{sss: string, philhealth: string, pagibig: string} */
    public function estimate(string $monthlyWage): array
    {
        $wage = is_numeric($monthlyWage) ? bcadd($monthlyWage, '0', 2) : '0.00';
        if (bccomp($wage, '0', 2) <= 0) {
            return ['sss' => '0.00', 'philhealth' => '0.00', 'pagibig' => '0.00'];
        }

        // SSS uses a monthly salary credit in steps of 500, between a floor and a ceiling.
        $credit = bcmul(bcdiv($wage, '500', 0), '500', 2);
        $credit = bccomp($credit, self::SSS_FLOOR, 2) < 0 ? self::SSS_FLOOR : (bccomp($credit, self::SSS_CEILING, 2) > 0 ? self::SSS_CEILING : $credit);

        $phil = bccomp($wage, self::PHILHEALTH_FLOOR, 2) < 0 ? self::PHILHEALTH_FLOOR : (bccomp($wage, self::PHILHEALTH_CEILING, 2) > 0 ? self::PHILHEALTH_CEILING : $wage);
        $pagibig = bccomp($wage, self::PAGIBIG_CEILING, 2) > 0 ? self::PAGIBIG_CEILING : $wage;

        return [
            'sss' => bcmul($credit, self::SSS_RATE, 2),
            'philhealth' => bcmul($phil, self::PHILHEALTH_RATE, 2),
            'pagibig' => bcmul($pagibig, self::PAGIBIG_RATE, 2),
        ];
    }
}
