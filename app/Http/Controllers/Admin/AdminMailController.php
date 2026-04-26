<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminMailThread;
use App\Models\User;
use App\Services\Admin\AdminMailboxService;
use App\Support\PlanType;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminMailController extends Controller
{
    public function index(Request $request, AdminMailboxService $mailboxService): View
    {
        $threads = AdminMailThread::query()
            ->with(['recipient:id,name,email,plan_type,status', 'messages' => fn ($query) => $query->latest()->limit(1)])
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at')
            ->paginate(18);

        $selectedThread = null;
        if ($request->filled('thread')) {
            $selectedThread = AdminMailThread::query()
                ->with(['recipient:id,name,email,plan_type,status', 'messages' => fn ($query) => $query->orderBy('created_at')])
                ->find($request->integer('thread'));
        }

        return view('admin.mail.index', [
            'threads' => $threads,
            'selectedThread' => $selectedThread,
            'students' => User::query()->where('role', 'student')->orderBy('name')->get(['id', 'name', 'email', 'plan_type', 'status']),
            'planTypes' => PlanType::all(),
            'syncStatus' => $mailboxService->syncStatus(),
        ]);
    }

    public function store(Request $request, AdminMailboxService $mailboxService): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:190'],
            'body' => ['required', 'string', 'max:10000'],
            'recipient_user_ids' => ['nullable', 'array'],
            'recipient_user_ids.*' => ['nullable', 'exists:users,id'],
            'audience_plan_types' => ['nullable', 'array'],
            'audience_plan_types.*' => ['nullable', 'in:trial,free,premium'],
            'audience_statuses' => ['nullable', 'array'],
            'audience_statuses.*' => ['nullable', 'in:active,inactive'],
            'manual_emails' => ['nullable', 'string', 'max:2000'],
        ]);

        $results = $mailboxService->compose($request->user(), $data);

        if (empty($results)) {
            return back()->withErrors([
                'subject' => 'Choose at least one student audience, recipient user, or valid email address.',
            ])->withInput();
        }

        $successCount = collect($results)->where('status', 'sent')->count();
        $failedCount = collect($results)->where('status', 'failed')->count();
        $latestThreadId = collect($results)->last()?->thread_id;

        return redirect()
            ->route('admin.mail.index', array_filter(['thread' => $latestThreadId]))
            ->with('status', "Mail compose finished. Sent {$successCount}, failed {$failedCount}.");
    }

    public function reply(Request $request, AdminMailThread $thread, AdminMailboxService $mailboxService): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:190'],
            'body' => ['required', 'string', 'max:10000'],
        ]);

        $message = $mailboxService->reply($request->user(), $thread, $data);

        return redirect()
            ->route('admin.mail.index', ['thread' => $thread->id])
            ->with('status', $message->status === 'sent' ? 'Reply sent successfully.' : 'Reply was stored, but delivery failed.');
    }
}
