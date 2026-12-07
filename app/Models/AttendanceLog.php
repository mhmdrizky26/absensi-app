<?php

namespace App\Models;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['attendance_id', 'from_status', 'to_status', 'source', 'changed_by', 'reason'])]
class AttendanceLog extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    /**
     * Keep the names in the log itself: it outlives the mark, the student and
     * the account that made the change.
     */
    protected static function booted(): void
    {
        static::creating(function (AttendanceLog $log): void {
            $log->student_id = $log->attendance?->student_id;
            $log->student_name = $log->attendance?->student?->name;
            $log->attendance_date = $log->attendance?->date;
            $log->changed_by_name = $log->changer?->name;
        });
    }

    protected function casts(): array
    {
        return [
            'from_status' => AttendanceStatus::class,
            'to_status' => AttendanceStatus::class,
            'source' => AttendanceSource::class,
            'reason' => 'encrypted',
            'attendance_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Attendance, $this>
     */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
