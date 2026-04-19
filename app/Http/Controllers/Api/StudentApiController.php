<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StudentDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class StudentApiController extends Controller
{
    public function bootstrap(Request $request, StudentDashboardService $dashboardService): JsonResponse
    {
        return response()->json($dashboardService->bootstrap($request->user()));
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:25'],
            'state' => ['nullable', 'string', 'max:120'],
            'district' => ['nullable', 'string', 'max:120'],
            'preferred_language' => ['required', 'string', 'max:30'],
            'selected_exam_id' => ['nullable', 'exists:exams,id'],
            'target_exam_date' => ['nullable', 'date'],
            'avatar' => ['nullable', 'image', 'max:4096'],
        ]);

        if ($request->hasFile('avatar')) {
            $data['avatar_url'] = $request->file('avatar')->store('avatars', 'public');
            $data['avatar_url'] = '/storage/'.$data['avatar_url'];
        }

        $request->user()->update($data);

        return response()->json([
            'status' => 'saved',
            'user' => $request->user()->fresh('exam'),
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'old_password' => ['required', 'current_password'],
            'new_password' => [
                'required',
                'confirmed',
                Password::min(8)->letters()->numbers()->symbols(),
            ],
        ], [
            'old_password.current_password' => 'Your current password is incorrect.',
        ]);

        $request->user()->update([
            'password' => Hash::make($data['new_password']),
        ]);

        return response()->json([
            'status' => 'saved',
            'message' => 'Password updated successfully.',
        ]);
    }
}
