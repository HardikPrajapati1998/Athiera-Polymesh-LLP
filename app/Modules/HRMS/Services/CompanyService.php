<?php

namespace App\Modules\HRMS\Services;

use App\Models\User;
use App\Modules\HRMS\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CompanyService extends ResourceService
{
    protected function model(): string
    {
        return Company::class;
    }

    protected function auditKey(): string
    {
        return 'company';
    }

    protected function searchable(): array
    {
        return ['name', 'code', 'city', 'email'];
    }

    protected function scopedQuery(User $user): Builder
    {
        return $this->scope->constrain(Company::query(), $user, 'id');
    }

    protected function counts(): array
    {
        return ['branches', 'departments'];
    }

    protected function assertDeletable(Model $model): void
    {
        if ($model->branches()->exists() || $model->departments()->exists() || $model->designations()->exists()) {
            throw ValidationException::withMessages(['company' => 'Remove or move this company\'s branches, departments and designations before deleting it.']);
        }
    }

    public function storeLogo(Company $company, UploadedFile $file, User $actor): Company
    {
        $path = $file->store('hrms/company-logos', 'local');
        $previous = $company->logo_path;
        $company->forceFill(['logo_path' => $path])->save();
        $this->auditLogger->record($actor, 'hrms.company.logo-updated', $company, ['logo_path' => $previous], ['logo_path' => $path]);

        if ($previous !== null) {
            Storage::disk('local')->delete($previous);
        }

        return $company->refresh();
    }
}
