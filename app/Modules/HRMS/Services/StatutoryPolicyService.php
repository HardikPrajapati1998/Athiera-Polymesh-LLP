<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\StatutoryPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Effective-dated statutory and payroll rules (PF, ESI, professional tax, TDS, overtime).
 * Rates and thresholds are data, so a rule change is a new row with a later effective date.
 */
class StatutoryPolicyService extends ResourceService
{
    public const TYPES = ['pf', 'esi', 'pt', 'tds', 'overtime'];

    protected function model(): string
    {
        return StatutoryPolicy::class;
    }

    protected function auditKey(): string
    {
        return 'statutory-policy';
    }

    protected function searchable(): array
    {
        return ['type', 'note'];
    }

    protected function filterable(): array
    {
        return ['is_active', 'company_id', 'type'];
    }

    protected function relations(): array
    {
        return ['company:id,name,code'];
    }

    protected function ordering(Builder $query): Builder
    {
        return $query->orderBy('type')->orderByDesc('effective_from');
    }

    protected function scopedQuery(User $user): Builder
    {
        return $this->scope->constrain(StatutoryPolicy::query(), $user, 'company_id');
    }

    protected function assertWritable(User $actor, array $data, ?Model $model = null): void
    {
        $companyId = $data['company_id'] ?? $model?->company_id;
        $type = $data['type'] ?? $model?->type;

        if (! $this->scope->allows($actor, $companyId)) {
            throw new AuthorizationException('You do not have access to this company.');
        }

        $from = $data['effective_from'] ?? $model?->effective_from?->toDateString();

        if (StatutoryPolicy::query()->where('company_id', $companyId)->where('type', $type)->whereDate('effective_from', $from)->when($model, fn (Builder $query) => $query->whereKeyNot($model->getKey()))->exists()) {
            throw ValidationException::withMessages(['effective_from' => 'A rule of this type already starts on that date.']);
        }

        $this->assertConfig($type, $data['config'] ?? $model?->config ?? []);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function assertConfig(string $type, array $config): void
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['config' => $message]);
        $number = fn (string $key, float $min = 0, float $max = INF): bool => isset($config[$key]) && is_numeric($config[$key]) && $config[$key] >= $min && $config[$key] <= $max;

        match ($type) {
            'pf' => $number('employee_rate', 0, 100) && $number('employer_rate', 0, 100) && (! isset($config['wage_ceiling']) || $number('wage_ceiling')) ?: $fail('PF needs employee_rate, employer_rate (0-100) and an optional wage_ceiling.'),
            'esi' => $number('employee_rate', 0, 100) && $number('employer_rate', 0, 100) && $number('gross_threshold') ?: $fail('ESI needs employee_rate, employer_rate (0-100) and gross_threshold.'),
            'overtime' => $number('multiplier') && $number('hours_per_day', 1, 24) ?: $fail('Overtime needs a multiplier and hours_per_day (1-24).'),
            'pt' => $this->validSlabs($config['slabs'] ?? null, 'from', 'to', 'amount') ?: $fail('Professional tax needs slabs with from, to (blank = no limit) and amount.'),
            'tds' => ($this->validSlabs($config['slabs'] ?? null, null, 'upto', 'rate') && $number('standard_deduction') && $number('rebate_threshold') && $number('cess_percent', 0, 100)) ?: $fail('TDS needs slabs (upto, rate), standard_deduction, rebate_threshold and cess_percent.'),
            default => $fail('Unknown rule type.'),
        };
    }

    private function validSlabs(mixed $slabs, ?string $from, string $limit, string $value): bool
    {
        if (! is_array($slabs) || $slabs === []) {
            return false;
        }

        $previous = -1.0;

        foreach (array_values($slabs) as $index => $slab) {
            $bound = $slab[$limit] ?? null;

            if (! is_array($slab) || ! is_numeric($slab[$value] ?? null) || $slab[$value] < 0 || ($from !== null && ! is_numeric($slab[$from] ?? null)) || ($bound !== null && ! is_numeric($bound))) {
                return false;
            }

            if ($bound === null ? $index !== count($slabs) - 1 : $bound <= $previous) {
                return false;
            }

            $previous = $bound === null ? $previous : (float) $bound;
        }

        return true;
    }
}
