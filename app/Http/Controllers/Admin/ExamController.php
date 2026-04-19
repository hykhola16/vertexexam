<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ExamController extends Controller
{
    public function index(): View
    {
        return view('admin.exams.index', [
            'exams' => Exam::query()->withCount('subjects')->latest()->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'unique:exams,slug'],
            'code' => ['nullable', 'string', 'max:30', 'unique:exams,code'],
            'description' => ['nullable', 'string'],
            'theme_color' => ['nullable', 'string'],
            'accent_color' => ['nullable', 'string'],
        ]);

        Exam::create($data + [
            'status' => 'active',
            'highlights' => ['AI mentor', 'Mock intelligence', 'Revision engine'],
        ]);

        return back()->with('status', 'Exam created.');
    }

    public function update(Request $request, Exam $exam): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['required', 'string'],
            'theme_color' => ['nullable', 'string'],
            'accent_color' => ['nullable', 'string'],
        ]);

        $exam->update($data);

        return back()->with('status', 'Exam updated.');
    }
}
