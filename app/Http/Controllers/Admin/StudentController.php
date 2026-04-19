<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.students.index', [
            'students' => User::query()
                ->with('exam')
                ->where('role', 'student')
                ->when($request->filled('plan_type'), fn ($query) => $query->where('plan_type', $request->string('plan_type')))
                ->latest()
                ->paginate(18),
        ]);
    }

    public function show(User $user): View
    {
        return view('admin.students.show', [
            'student' => $user->load('exam', 'subscriptions.pricingPlan'),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string'],
            'plan_type' => ['required', 'string'],
            'selected_exam_id' => ['nullable', 'exists:exams,id'],
        ]);

        $user->update($data);

        return back()->with('status', 'Student updated.');
    }
}
