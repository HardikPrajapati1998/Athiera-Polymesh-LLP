<?php

namespace Database\Seeders;

use App\Modules\HRMS\Models\Company;
use App\Modules\HRMS\Models\DocumentCategory;
use App\Modules\HRMS\Models\ExpenseCategory;
use App\Modules\HRMS\Models\TrainingCategory;
use Illuminate\Database\Seeder;

/**
 * Optional starter lists for every existing company: document, expense and training categories.
 * Run on demand with `php artisan db:seed --class=HrmsSampleConfigurationSeeder`. It sets no limits, rates or policies, and is safe to re-run.
 */
class HrmsSampleConfigurationSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Company::query()->get() as $company) {
            foreach ([['Identity proof', 'IDENTITY', false], ['Address proof', 'ADDRESS', false], ['Education certificate', 'EDUCATION', false], ['Experience letter', 'EXPERIENCE', false], ['Employment contract', 'CONTRACT', true], ['Work permit / visa', 'PERMIT', true]] as [$name, $code, $expiry]) {
                DocumentCategory::query()->firstOrCreate(['company_id' => $company->getKey(), 'code' => $code], ['name' => $name, 'requires_expiry' => $expiry, 'is_active' => true]);
            }

            foreach ([['Travel', 'TRAVEL'], ['Accommodation', 'STAY'], ['Meals', 'MEALS'], ['Office supplies', 'SUPPLIES'], ['Communication', 'COMMS']] as [$name, $code]) {
                ExpenseCategory::query()->firstOrCreate(['company_id' => $company->getKey(), 'code' => $code], ['name' => $name, 'requires_receipt' => true, 'is_active' => true]);
            }

            foreach ([['Technical', 'TECH'], ['Compliance and safety', 'COMPLIANCE'], ['Leadership', 'LEAD'], ['Induction', 'INDUCT']] as [$name, $code]) {
                TrainingCategory::query()->firstOrCreate(['company_id' => $company->getKey(), 'code' => $code], ['name' => $name, 'is_active' => true]);
            }
        }
    }
}
