<?php

namespace App\Services;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountDeletionService
{
    public function pendingForUser(User $user): ?AccountDeletionRequest
    {
        return AccountDeletionRequest::query()
            ->pending()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();
    }

    public function request(User $user, string $source = 'website', array $meta = []): AccountDeletionRequest
    {
        $existing = $this->pendingForUser($user);
        if ($existing) {
            return $existing;
        }

        return AccountDeletionRequest::query()->create([
            'user_id' => $user->id,
            'status' => 'pending',
            'source' => $source,
            'user_name' => $user->name,
            'user_email' => $user->email,
            'user_phone' => $user->phone,
            'requested_at' => now(),
            'scheduled_for' => now()->addDays(7),
            'meta' => $meta,
        ]);
    }

    public function withdraw(User $user): AccountDeletionRequest
    {
        $pending = $this->pendingForUser($user);

        if (! $pending) {
            throw ValidationException::withMessages([
                'deletion_request' => 'No active account deletion request was found.',
            ]);
        }

        $pending->update([
            'status' => 'withdrawn',
            'withdrawn_at' => now(),
        ]);

        return $pending->fresh();
    }

    public function payload(?AccountDeletionRequest $request): ?array
    {
        if (! $request) {
            return null;
        }

        return [
            'id' => $request->id,
            'status' => $request->status,
            'source' => $request->source,
            'requested_at' => optional($request->requested_at)->toIso8601String(),
            'scheduled_for' => optional($request->scheduled_for)->toIso8601String(),
            'withdrawn_at' => optional($request->withdrawn_at)->toIso8601String(),
            'processed_at' => optional($request->processed_at)->toIso8601String(),
        ];
    }

    public function processDueRequests(int $limit = 200): array
    {
        $processed = 0;
        $skipped = 0;

        $requests = AccountDeletionRequest::query()
            ->with('user')
            ->pending()
            ->where('scheduled_for', '<=', now())
            ->orderBy('scheduled_for')
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get();

        foreach ($requests as $request) {
            $result = DB::transaction(function () use ($request): string {
                /** @var AccountDeletionRequest|null $lockedRequest */
                $lockedRequest = AccountDeletionRequest::query()
                    ->with('user')
                    ->lockForUpdate()
                    ->find($request->id);

                if (! $lockedRequest || $lockedRequest->status !== 'pending' || ! $lockedRequest->scheduled_for || $lockedRequest->scheduled_for->isFuture()) {
                    return 'skipped';
                }

                $lockedRequest->forceFill([
                    'status' => 'processed',
                    'processed_at' => now(),
                    'purge_after' => now()->addDays(90),
                    'user_name' => 'Deleted user',
                    'user_email' => 'deleted-'.$lockedRequest->id.'@privacy.invalid',
                    'user_phone' => null,
                    'meta' => [
                        'source' => $lockedRequest->source,
                        'request_proof' => data_get($lockedRequest->meta, 'request_fingerprint'),
                    ],
                ])->save();

                if ($lockedRequest->user) {
                    $lockedRequest->user->tokens()->delete();
                    $lockedRequest->user->delete();
                }

                return 'processed';
            });

            if ($result === 'processed') {
                $processed++;
            } else {
                $skipped++;
            }
        }

        return [
            'processed' => $processed,
            'skipped' => $skipped,
            'purged' => AccountDeletionRequest::query()
                ->where('status', 'processed')
                ->whereNotNull('purge_after')
                ->where('purge_after', '<=', now())
                ->delete(),
        ];
    }
}
