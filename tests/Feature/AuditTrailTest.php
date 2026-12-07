<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\GateStation;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $academicYear;

    private Classroom $classroom;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 9, 28)->setTime(7, 0)); // Senin
        config(['attendance.school_days' => [1, 2, 3, 4, 5]]);

        $this->academicYear = AcademicYear::factory()->active()->create();
        $this->classroom = Classroom::factory()->for($this->academicYear)->create(['name' => 'VII-A']);
        $this->student = Student::factory()->create(['name' => 'Ayu']);
        $this->student->placeIn($this->classroom, $this->academicYear);
    }

    private function correctMark(User $user): void
    {
        $this->actingAs($user)->post('/rekap/koreksi', [
            'student_id' => $this->student->id,
            'date' => '2026-09-28',
            'status' => 'S',
            'reason' => 'Ada surat dokter',
        ])->assertSessionHas('success');
    }

    public function test_successful_and_failed_logins_are_recorded_without_the_password(): void
    {
        $user = User::factory()->admin()->create(['username' => 'kepala']);

        $this->post('/masuk', ['username' => 'kepala', 'password' => 'salah-sekali']);
        $this->post('/masuk', ['username' => 'kepala', 'password' => 'password']);

        [$failed, $succeeded] = AuditLog::orderBy('id')->get()->all();

        $this->assertSame(['login.store', 'gagal', null, 'kepala'], [$failed->action, $failed->outcome, $failed->user_id, $failed->payload['username']]);
        $this->assertSame(['login.store', 'berhasil', $user->id, $user->name], [$succeeded->action, $succeeded->outcome, $succeeded->user_id, $succeeded->actor_name]);
        $this->assertArrayNotHasKey('password', $succeeded->payload);
    }

    public function test_account_changes_record_who_what_and_from_where(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->post('/pengguna', [
            'name' => 'Bu Rina', 'username' => 'rina', 'role' => 'guru', 'is_active' => true, 'password' => 'rahasia-sekali',
        ])->assertSessionHas('success');

        $log = AuditLog::sole();

        $this->assertSame(['users.store', 'berhasil', $admin->id, '10.0.0.9', 'guru'], [$log->action, $log->outcome, $log->user_id, $log->ip_address, $log->payload['role']]);
        $this->assertArrayNotHasKey('password', $log->payload);
        $this->assertStringNotContainsString('rina', DB::table('audit_logs')->value('payload'), 'Isi log disimpan terenkripsi.');
    }

    public function test_a_blocked_attempt_is_recorded_as_rejected(): void
    {
        $guru = User::factory()->create();

        $this->actingAs($guru)->get('/pengguna')->assertForbidden();

        $this->assertSame(['users.index', 'ditolak', 403, $guru->id], array_values(AuditLog::sole()->only(['action', 'outcome', 'status', 'user_id'])));
    }

    public function test_data_exports_are_recorded_but_ordinary_pages_are_not(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/siswa')->assertOk();
        $this->assertDatabaseCount('audit_logs', 0);

        $this->actingAs($admin)->get('/siswa/ekspor')->assertOk();
        $this->assertSame('students.export', AuditLog::sole()->action);
    }

    public function test_deleting_a_record_keeps_its_name_in_the_log(): void
    {
        $this->actingAs(User::factory()->admin()->create())->delete("/siswa/{$this->student->id}")->assertSessionHas('success');

        $this->assertSame("Student#{$this->student->id} Ayu", AuditLog::sole()->subject);
    }

    public function test_gate_scans_are_recorded_by_tab_without_card_tokens_and_heartbeats_are_not(): void
    {
        config(['attendance.enforce_window' => false]);
        GateStation::factory()->create(['name' => 'Tab 1', 'code' => 'TAB1']);

        $login = $this->post('/kode', ['code' => 'TAB1']);
        $this->withCookie('gate_station', $login->getCookie('gate_station')->getValue())->withCredentials();

        $this->postJson('/gerbang/status', ['pending' => 0])->assertOk();
        $this->postJson('/gerbang/scan', ['scans' => [['ref' => 'a', 'payload' => $this->student->qrPayload()]]])->assertOk();

        $this->assertSame(['code.login.store', 'gate.scan'], AuditLog::orderBy('id')->pluck('action')->all());
        $this->assertArrayNotHasKey('code', AuditLog::orderBy('id')->first()->payload);

        $scan = AuditLog::orderByDesc('id')->first();
        $this->assertSame('Tab 1', $scan->actor_name);
        $this->assertSame([['ref' => 'a']], $scan->payload['scans']);
    }

    public function test_audit_logs_cannot_be_changed(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/siswa/ekspor');

        $this->expectException(LogicException::class);

        AuditLog::sole()->update(['action' => 'lain']);
    }

    public function test_audit_logs_cannot_be_deleted(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/siswa/ekspor');

        $this->expectException(LogicException::class);

        AuditLog::sole()->delete();
    }

    public function test_mark_history_survives_deleting_the_student_and_the_teacher(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Pak Admin']);
        $teacher = User::factory()->waliKelas()->create(['name' => 'Bu Wali']);
        $this->classroom->update(['homeroom_teacher_id' => $teacher->id]);
        $this->correctMark($teacher);

        $this->actingAs($admin)->delete("/siswa/{$this->student->id}");
        $this->actingAs($admin)->delete("/pengguna/{$teacher->id}");

        $log = AttendanceLog::sole();
        $this->assertSame(['Ayu', '2026-09-28', 'Bu Wali', 'Ada surat dokter'], [$log->student_name, $log->attendance_date->toDateString(), $log->changed_by_name, $log->reason]);
        $this->assertNull($log->attendance_id);
    }

    public function test_mark_history_cannot_be_changed(): void
    {
        $this->correctMark(User::factory()->admin()->create());

        $this->expectException(LogicException::class);

        AttendanceLog::sole()->update(['reason' => 'Diubah']);
    }

    public function test_a_classroom_with_attendance_history_cannot_be_deleted(): void
    {
        Attendance::factory()->create(['student_id' => $this->student->id, 'classroom_id' => $this->classroom->id, 'date' => '2026-09-28']);
        $this->student->placeIn(null, $this->academicYear);

        $this->actingAs(User::factory()->admin()->create())
            ->delete("/kelas/{$this->classroom->id}")
            ->assertSessionHas('error');

        $this->assertModelExists($this->classroom);
        $this->assertDatabaseCount('attendances', 1);
    }
}
