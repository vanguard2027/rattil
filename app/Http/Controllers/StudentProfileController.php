<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('student.profile', ['student' => $request->user()->student]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'father_name' => ['required', 'string', 'max:100'],
            'grandfather_name' => ['required', 'string', 'max:100'],
            'family_name' => ['required', 'string', 'max:100'],
            'birth_date' => ['required', 'date', 'before_or_equal:today'],
            'address' => ['required', 'string', 'max:255'],
            'school' => ['required', 'string', 'max:255'],
            'grade' => ['required', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:30'],
            'guardian_phone' => ['required', 'string', 'max:30'],
            'guardian_phone_country_code' => ['required', 'in:+972,+970'],
        ]);

        $student = $request->user()->student;
        if (! $student) {
            abort(404);
        }

        $student->user->update(['name' => implode(' ', [
            trim($data['first_name']), trim($data['father_name']),
            trim($data['grandfather_name']), trim($data['family_name']),
        ])]);
        $student->update($data);

        return redirect()->route('student.dashboard')->with('status', 'تم حفظ البيانات الشخصية والتعليمية.');
    }
}
