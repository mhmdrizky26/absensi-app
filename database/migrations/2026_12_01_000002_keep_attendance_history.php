<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mark history now survives deleting the mark, student or teacher, so it
     * keeps their names itself. Notes and reasons become TEXT because they are
     * stored encrypted.
     */
    public function up(): void
    {
        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->dropForeign(['attendance_id']);
        });

        Schema::table('attendance_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('attendance_id')->nullable()->change();
            $table->foreign('attendance_id')->references('id')->on('attendances')->nullOnDelete();
            $table->unsignedBigInteger('student_id')->nullable()->index();
            $table->string('student_name')->nullable();
            $table->date('attendance_date')->nullable();
            $table->string('changed_by_name')->nullable();
            $table->text('reason')->nullable()->change();
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->text('note')->nullable()->change();
        });
    }

    /**
     * Not reversible without losing the history of deleted marks.
     */
    public function down(): void
    {
        throw new RuntimeException('Riwayat absen yang sudah disimpan tidak bisa dikembalikan ke skema lama. Pulihkan dari backup.');
    }
};
