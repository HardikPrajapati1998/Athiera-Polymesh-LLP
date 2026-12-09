<?php

namespace App\Modules\HRMS\Support;

/**
 * Pure payroll arithmetic. Every statutory figure comes from the effective-dated policy config passed in;
 * nothing about PF, ESI, professional tax or TDS is hardcoded here.
 *
 * @phpstan-type Component array{id: int, name: string, code: string, type: string, is_basic: bool, is_pf_wage: bool, is_esi_wage: bool, is_taxable: bool, amount: float}
 */
class PayrollCalculator
{
    /**
     * @param  array{components: list<array<string, mixed>>, calendar_days: int, payable_days: float, overtime_minutes: int, adjustments: list<array<string, mixed>>, advances: list<array<string, mixed>>, policies: array<string, array<string, mixed>>}  $input
     * @return array{earnings: list<array<string, mixed>>, deductions: list<array<string, mixed>>, employer: list<array<string, mixed>>, gross: float, total_deductions: float, net: float, employer_total: float, lop_days: float, advance_recoveries: array<int, float>, warnings: list<string>}
     */
    public function calculate(array $input): array
    {
        $days = max(1, $input['calendar_days']);
        $payable = min(max($input['payable_days'], 0), $days);
        $ratio = $payable / $days;
        $policies = $input['policies'];
        $earnings = [];
        $deductions = [];
        $employer = [];
        $warnings = [];
        $fullGross = 0.0;
        $basicMonthly = 0.0;
        $pfWage = 0.0;
        $esiWage = 0.0;
        $taxable = 0.0;

        foreach ($input['components'] as $component) {
            $amount = (float) $component['amount'];

            if ($component['type'] === 'deduction') {
                $deductions[] = ['code' => $component['code'], 'name' => $component['name'], 'kind' => 'component', 'amount' => $this->money($amount)];

                continue;
            }

            $prorated = $this->money($amount * $ratio);
            $fullGross += $amount;
            $basicMonthly += $component['is_basic'] ? $amount : 0;
            $earnings[] = ['code' => $component['code'], 'name' => $component['name'], 'kind' => 'component', 'amount' => $prorated];
            $pfWage += $component['is_pf_wage'] ? $prorated : 0;
            $esiWage += $component['is_esi_wage'] ? $prorated : 0;
            $taxable += $component['is_taxable'] ? $prorated : 0;
        }

        $overtime = $this->overtime($policies['overtime'] ?? null, $basicMonthly, $days, $input['overtime_minutes']);

        if ($overtime > 0) {
            $earnings[] = ['code' => 'OT', 'name' => 'Overtime', 'kind' => 'overtime', 'amount' => $overtime];
            $esiWage += $overtime;
            $taxable += $overtime;
        }

        foreach ($input['adjustments'] as $adjustment) {
            $amount = $this->money((float) $adjustment['amount']);

            if ($adjustment['type'] === 'deduction') {
                $deductions[] = ['code' => 'ADJ', 'name' => $adjustment['description'], 'kind' => 'adjustment', 'amount' => $amount];

                continue;
            }

            $earnings[] = ['code' => strtoupper(substr((string) $adjustment['type'], 0, 3)), 'name' => $adjustment['description'], 'kind' => $adjustment['type'], 'amount' => $amount];
            $taxable += $amount;
            $esiWage += $amount;
        }

        $gross = $this->money(array_sum(array_column($earnings, 'amount')));

        if (isset($policies['pf'])) {
            $config = $policies['pf'];
            $wage = isset($config['wage_ceiling']) ? min($pfWage, (float) $config['wage_ceiling']) : $pfWage;
            $deductions[] = ['code' => 'PF', 'name' => 'Provident Fund', 'kind' => 'statutory', 'amount' => $this->money($wage * (float) $config['employee_rate'] / 100)];
            $employer[] = ['code' => 'PF', 'name' => 'Employer PF', 'amount' => $this->money($wage * (float) $config['employer_rate'] / 100)];
        }

        if (isset($policies['esi']) && $fullGross <= (float) $policies['esi']['gross_threshold']) {
            $config = $policies['esi'];
            $round = fn (float $value): float => ($config['round_up'] ?? false) ? ceil($value) : $this->money($value);
            $deductions[] = ['code' => 'ESI', 'name' => 'ESI', 'kind' => 'statutory', 'amount' => $round($esiWage * (float) $config['employee_rate'] / 100)];
            $employer[] = ['code' => 'ESI', 'name' => 'Employer ESI', 'amount' => $round($esiWage * (float) $config['employer_rate'] / 100)];
        }

        if (isset($policies['pt'])) {
            $deductions[] = ['code' => 'PT', 'name' => 'Professional Tax', 'kind' => 'statutory', 'amount' => $this->professionalTax($policies['pt'], $gross)];
        }

        if (isset($policies['tds'])) {
            $deductions[] = ['code' => 'TDS', 'name' => 'Income Tax (TDS)', 'kind' => 'statutory', 'amount' => $this->tds($policies['tds'], $taxable)];
        }

        $recoveries = [];

        foreach ($input['advances'] as $advance) {
            $amount = $this->money(min((float) $advance['installment'], (float) $advance['balance']));

            if ($amount > 0) {
                $recoveries[(int) $advance['id']] = $amount;
                $deductions[] = ['code' => 'ADV', 'name' => 'Salary advance recovery', 'kind' => 'advance', 'amount' => $amount];
            }
        }

        $deductions = array_values(array_filter($deductions, fn (array $row): bool => $row['amount'] > 0));
        $totalDeductions = $this->money(array_sum(array_column($deductions, 'amount')));
        $net = $this->money($gross - $totalDeductions);

        if ($net < 0) {
            $warnings[] = 'Deductions exceed earnings.';
        }

        return [
            'earnings' => array_values(array_filter($earnings, fn (array $row): bool => $row['amount'] > 0 || $row['kind'] === 'component')),
            'deductions' => $deductions, 'employer' => array_values(array_filter($employer, fn (array $row): bool => $row['amount'] > 0)),
            'gross' => $gross, 'total_deductions' => $totalDeductions, 'net' => $net,
            'employer_total' => $this->money(array_sum(array_column($employer, 'amount'))),
            'lop_days' => round($days - $payable, 2), 'advance_recoveries' => $recoveries, 'warnings' => $warnings,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $config
     */
    private function overtime(?array $config, float $basicMonthly, int $days, int $minutes): float
    {
        if ($config === null || $minutes <= 0 || $basicMonthly <= 0) {
            return 0.0;
        }

        $hourly = $basicMonthly / $days / max(1, (float) $config['hours_per_day']);

        return $this->money($hourly * ($minutes / 60) * (float) $config['multiplier']);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function professionalTax(array $config, float $gross): float
    {
        foreach ($config['slabs'] as $slab) {
            if ($gross >= (float) $slab['from'] && (($slab['to'] ?? null) === null || $gross <= (float) $slab['to'])) {
                return $this->money((float) $slab['amount']);
            }
        }

        return 0.0;
    }

    /**
     * Monthly TDS projected from this month's taxable earnings over twelve months.
     *
     * @param  array<string, mixed>  $config
     */
    private function tds(array $config, float $monthlyTaxable): float
    {
        $annual = max(0.0, $monthlyTaxable * 12 - (float) ($config['standard_deduction'] ?? 0));

        if ($annual <= (float) ($config['rebate_threshold'] ?? 0)) {
            return 0.0;
        }

        $tax = 0.0;
        $lower = 0.0;

        foreach ($config['slabs'] as $slab) {
            $upper = ($slab['upto'] ?? null) === null ? $annual : min($annual, (float) $slab['upto']);

            if ($upper > $lower) {
                $tax += ($upper - $lower) * (float) $slab['rate'] / 100;
            }

            $lower = max($lower, $upper);

            if ($lower >= $annual) {
                break;
            }
        }

        $tax += $tax * (float) ($config['cess_percent'] ?? 0) / 100;

        return $this->money($tax / 12);
    }

    private function money(float $value): float
    {
        return round($value, 2);
    }
}
