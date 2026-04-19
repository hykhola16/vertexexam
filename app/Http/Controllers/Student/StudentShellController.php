<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class StudentShellController extends Controller
{
    public function __invoke(): View
    {
        return view('student.app');
    }
}
