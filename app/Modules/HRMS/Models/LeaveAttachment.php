<?php

namespace App\Modules\HRMS\Models;

use App\Models\Document;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['application_id', 'document_id'])]
class LeaveAttachment extends Model
{
    protected $table = 'hrms_leave_attachments';

    public function application(): BelongsTo
    {
        return $this->belongsTo(LeaveApplication::class, 'application_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }
}
