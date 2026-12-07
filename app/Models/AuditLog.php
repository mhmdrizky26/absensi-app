<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One recorded request: who did what, when, from where and how it ended.
 */
#[Fillable(['user_id', 'actor_name', 'action', 'subject', 'outcome', 'status', 'method', 'payload', 'ip_address', 'user_agent'])]
class AuditLog extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'status' => 'integer',
            'user_id' => 'integer',
            'payload' => 'encrypted:array',
        ];
    }
}
