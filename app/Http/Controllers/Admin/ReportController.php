<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\MemorizationRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $from = $filters['from'] ?? now()->startOfMonth()->toDateString();
        $to = $filters['to'] ?? now()->toDateString();

        $base = AttendanceRecord::query()->whereHas('session', fn ($query) => $query->whereDate('session_date', '>=', $from)->whereDate('session_date', '<=', $to));
        $totals = ['sessions' => (clone $base)->distinct('class_session_id')->count('class_session_id'), 'records' => (clone $base)->count(), 'present' => (clone $base)->where('status', 'present')->count(), 'absent' => (clone $base)->where('status', 'absent')->count()];
        $students = AttendanceRecord::query()->join('students', 'students.id', '=', 'attendance_records.student_id')->join('users', 'users.id', '=', 'students.user_id')->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->when(Schema::hasColumn('class_sessions', 'deleted_at'), fn ($query) => $query->whereNull('class_sessions.deleted_at'))
            ->whereDate('class_sessions.session_date', '>=', $from)->whereDate('class_sessions.session_date', '<=', $to)->groupBy('students.id', 'users.name', 'students.first_name', 'students.family_name')->orderBy('users.name')
            ->selectRaw("students.id, users.name, students.first_name, students.family_name, COUNT(*) as total, SUM(CASE WHEN attendance_records.status = 'present' THEN 1 ELSE 0 END) as present, SUM(CASE WHEN attendance_records.status = 'absent' THEN 1 ELSE 0 END) as absent")
            ->paginate(25)->withQueryString();
        $memorizationCount = MemorizationRecord::whereDate('recited_at', '>=', $from)->whereDate('recited_at', '<=', $to)->count();

        return view('admin.reports.index', compact('from', 'to', 'totals', 'students', 'memorizationCount'));
    }
}
