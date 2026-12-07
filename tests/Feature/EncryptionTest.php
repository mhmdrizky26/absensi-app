<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\Classroom;
use App\Models\Dispensation;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EncryptionTest extends TestCase
{
    use RefreshDatabase;

    private const LETTER = "%PDF-1.4\nSurat dokter: Ayu sakit tifus";

    private Classroom $classroom;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 9, 28)->setTime(9, 0)); // Senin
        config(['attendance.school_days' => [1, 2, 3, 4, 5]]);
        Storage::fake('local');

        $academicYear = AcademicYear::factory()->active()->create();
        $this->classroom = Classroom::factory()->for($academicYear)->create();
        $this->student = Student::factory()->create(['name' => 'Ayu']);
        $this->student->placeIn($this->classroom, $academicYear);
    }

    private function recordSickLeave(): Attendance
    {
        $this->actingAs(User::factory()->admin()->create())->post('/izin', [
            'student_id' => $this->student->id,
            'status' => 'S',
            'from' => '2026-09-28',
            'to' => '2026-09-28',
            'note' => 'Sakit tifus',
            'attachment' => UploadedFile::fake()->createWithContent('surat.pdf', self::LETTER),
        ])->assertSessionHas('success');

        return Attendance::sole();
    }

    public function test_attendance_notes_and_log_reasons_are_stored_encrypted(): void
    {
        $attendance = $this->recordSickLeave();

        $storedNote = DB::table('attendances')->value('note');
        $storedReason = DB::table('attendance_logs')->value('reason');

        $this->assertStringNotContainsString('tifus', $storedNote);
        $this->assertStringNotContainsString('tifus', $storedReason);
        $this->assertSame('Sakit tifus', Crypt::decryptString($storedNote));
        $this->assertSame('Sakit tifus', $attendance->note);
        $this->assertSame('Sakit tifus', AttendanceLog::sole()->reason);
    }

    public function test_a_sick_letter_is_encrypted_on_disk_and_decrypted_for_staff(): void
    {
        $attendance = $this->recordSickLeave();

        $this->assertStringNotContainsString('tifus', Storage::disk('local')->get($attendance->attachment_path));

        $response = $this->get("/surat/{$attendance->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(self::LETTER, $response->getContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_a_dispensation_letter_is_encrypted_on_disk_and_decrypted_for_staff(): void
    {
        $this->actingAs(User::factory()->guruPiket()->create())->post('/dispensasi', [
            'student_id' => $this->student->id,
            'from' => '2026-09-28',
            'to' => '2026-09-28',
            'reason' => 'Lomba',
            'attachment' => UploadedFile::fake()->createWithContent('tugas.pdf', self::LETTER),
        ])->assertSessionHas('success');

        $dispensation = Dispensation::sole();

        $this->assertStringNotContainsString('tifus', Storage::disk('local')->get($dispensation->attachment_path));
        $this->assertSame(self::LETTER, $this->get("/dispensasi/{$dispensation->id}/surat")->assertOk()->getContent());
    }

    public function test_the_migration_encrypts_data_saved_before_and_can_run_twice(): void
    {
        $attendance = Attendance::factory()->create(['student_id' => $this->student->id, 'classroom_id' => $this->classroom->id, 'attachment_path' => 'surat/lama.pdf']);
        DB::table('attendances')->update(['note' => 'Catatan lama']);
        DB::table('attendance_logs')->insert(['attendance_id' => $attendance->id, 'to_status' => 'S', 'source' => 'staf', 'reason' => 'Alasan lama', 'created_at' => now()]);
        Storage::disk('local')->put('surat/lama.pdf', self::LETTER);

        $migration = require database_path('migrations/2026_12_01_000003_encrypt_existing_attendance_data.php');
        $migration->up();
        $migration->up();

        $this->assertSame('Catatan lama', Attendance::sole()->note);
        $this->assertSame('Alasan lama', AttendanceLog::sole()->reason);
        $this->assertSame('Ayu', AttendanceLog::sole()->student_name);
        $this->assertSame(self::LETTER, Crypt::decryptString(Storage::disk('local')->get('surat/lama.pdf')));
    }

    public function test_session_data_is_encrypted(): void
    {
        $this->assertTrue(config('session.encrypt'));
    }
}
