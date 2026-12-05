<?php

namespace App\Http\Controllers;

use App\Models\Circle;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TeacherDashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $teacher = $request->user()->teacher;
        $circles = $teacher ? Circle::withCount(['enrollments as students_count' => fn ($query) => $query->where('status', 'active')->whereNull('ended_at')])->where('teacher_id', $teacher->id)->where('is_active', true)->orderedByEducationStage()->get() : collect();
        return view('dashboard.teacher', compact('circles'));
    }
}
