<?php

namespace App\Http\Controllers\Staff;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Support\EncryptedAttachment;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AttachmentController extends Controller
{
    /**
     * Show the parent's letter attached to a Sakit/Izin mark. Letters are
     * kept on the private disk; a wali kelas sees only their own class's,
     * except on their duty day.
     */
    public function show(Request $request, Attendance $attendance): Response
    {
        $user = $request->user();

        abort_if($attendance->attachment_path === null, 404);
        abort_if(
            $user->hasRole(Role::Guru) && ! $user->isOnDuty() && $user->currentHomeroom()?->id !== $attendance->classroom_id,
            403,
        );

        return EncryptedAttachment::response($attendance->attachment_path);
    }
}
