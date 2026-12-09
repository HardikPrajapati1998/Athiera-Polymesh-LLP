<?php

namespace App\Models;

use Database\Factories\UserLoginEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'email', 'successful', 'ip_address', 'user_agent', 'occurred_at'])]
class UserLoginEvent extends Model
{
    /** @use HasFactory<UserLoginEventFactory> */
    use HasFactory;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['successful' => 'boolean', 'occurred_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
