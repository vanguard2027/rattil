<?php

namespace App\Http\Controllers;

use App\Models\StudentMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentNotificationsController extends Controller
{
    public function index(Request $request): View
    {
        $student = $request->user()->student;
        abort_unless($student, 404);

        return view('student.notifications', [
            'messages' => $student->messages()->with('sender')->latest()->paginate(15),
            'unreadCount' => $student->messages()->whereNull('read_at')->count(),
        ]);
    }

    public function markRead(Request $request, StudentMessage $message): RedirectResponse
    {
        abort_unless($message->student_id === $request->user()->student?->id, 404);
        $message->update(['read_at' => now()]);

        return back()->with('status', 'تم تحديد الإشعار كمقروء.');
    }
}
