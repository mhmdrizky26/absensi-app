<?php

use App\Support\EncryptedAttachment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Fill the names on older mark history, then encrypt the notes, reasons and
     * letters saved before encryption. Safe to run again: encrypted values are
     * skipped.
     */
    public function up(): void
    {
        DB::table('attendance_logs')
            ->join('attendances', 'attendances.id', '=', 'attendance_logs.attendance_id')
            ->join('students', 'students.id', '=', 'attendances.student_id')
            ->leftJoin('users', 'users.id', '=', 'attendance_logs.changed_by')
            ->whereNull('attendance_logs.student_id')
            ->update([
                'attendance_logs.student_id' => DB::raw('attendances.student_id'),
                'attendance_logs.student_name' => DB::raw('students.name'),
                'attendance_logs.attendance_date' => DB::raw('attendances.date'),
                'attendance_logs.changed_by_name' => DB::raw('users.name'),
            ]);

        $this->encryptColumn('attendances', 'note');
        $this->encryptColumn('attendance_logs', 'reason');

        DB::table('attendances')->whereNotNull('attachment_path')->pluck('attachment_path')
            ->merge(DB::table('dispensations')->whereNotNull('attachment_path')->pluck('attachment_path'))
            ->unique()
            ->each(fn (string $path) => EncryptedAttachment::encryptExisting($path));
    }

    /**
     * Left encrypted: turning health data back into plain text is not wanted.
     */
    public function down(): void {}

    private function encryptColumn(string $table, string $column): void
    {
        DB::table($table)->whereNotNull($column)->chunkById(200, function ($rows) use ($table, $column): void {
            foreach ($rows as $row) {
                if (! Crypt::appearsEncrypted($row->{$column})) {
                    DB::table($table)->where('id', $row->id)->update([$column => Crypt::encryptString($row->{$column})]);
                }
            }
        });
    }
};
