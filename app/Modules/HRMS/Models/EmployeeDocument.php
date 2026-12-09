<?php

namespace App\Modules\HRMS\Models;

use App\Models\Document;
use App\Models\User;
use App\Modules\HRMS\Models\Concerns\TracksActors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['employee_id', 'document_id', 'category', 'title', 'expiry_date', 'verified_at', 'verified_by', 'status', 'verification_note', 'renewal_of_id', 'is_current', 'reminder_sent_at'])]
class EmployeeDocument extends Model
{
    use SoftDeletes, TracksActors;

    protected $table = 'hrms_employee_documents';

    protected function casts(): array
    {
        return ['expiry_date' => 'date', 'verified_at' => 'datetime', 'is_current' => 'boolean', 'reminder_sent_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function renewalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewal_of_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
