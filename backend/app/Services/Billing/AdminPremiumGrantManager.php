<?php

namespace App\Services\Billing;

use App\Models\User;
use App\Services\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdminPremiumGrantManager
{
    public function __construct(private readonly AuditWriter $audit) {}

    /** @return array<string,mixed> */
    public function grant(User $student, int $durationDays, string $reason, int $actorId, ?string $requestId): array
    {
        return DB::transaction(function () use ($student, $durationDays, $reason, $actorId, $requestId): array {
            $locked = User::whereKey($student->id)->lockForUpdate()->firstOrFail();
            $this->assertStudent($locked);
            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['user' => 'Only an active student can receive premium access.']);
            }
            $existing = DB::table('admin_premium_grants')->where('user_id', $locked->id)
                ->where('status', 'active')->whereNull('revoked_at')->where('expires_at', '>', now())
                ->lockForUpdate()->first();
            if ($existing) {
                throw ValidationException::withMessages(['user' => 'This student already has an active admin premium grant.']);
            }

            $startsAt = now();
            $expiresAt = $startsAt->copy()->addDays($durationDays);
            $id = (int) DB::table('admin_premium_grants')->insertGetId([
                'user_id' => $locked->id,
                'starts_at' => $startsAt,
                'expires_at' => $expiresAt,
                'status' => 'active',
                'reason' => $reason,
                'granted_by' => $actorId,
                'created_at' => $startsAt,
                'updated_at' => $startsAt,
            ]);
            $this->audit->record($actorId, 'student.premium_granted', 'user', (string) $locked->id, [
                'grant_id' => $id,
                'duration_days' => $durationDays,
                'expires_at' => $expiresAt->toIso8601String(),
                'reason' => $reason,
            ], $requestId);

            return ['id' => $id, 'status' => 'active', 'starts_at' => $startsAt,
                'expires_at' => $expiresAt, 'duration_days' => $durationDays];
        }, 3);
    }

    /** @return array<string,mixed> */
    public function revoke(User $student, string $reason, int $actorId, ?string $requestId): array
    {
        return DB::transaction(function () use ($student, $reason, $actorId, $requestId): array {
            $locked = User::whereKey($student->id)->lockForUpdate()->firstOrFail();
            $this->assertStudent($locked);
            $grant = DB::table('admin_premium_grants')->where('user_id', $locked->id)
                ->where('status', 'active')->whereNull('revoked_at')->where('expires_at', '>', now())
                ->orderByDesc('id')->lockForUpdate()->first();
            if (! $grant) {
                throw ValidationException::withMessages(['user' => 'No active admin premium grant exists for this student.']);
            }
            DB::table('admin_premium_grants')->where('id', $grant->id)->update([
                'status' => 'revoked',
                'revoked_at' => now(),
                'revoked_by' => $actorId,
                'revocation_reason' => $reason,
                'updated_at' => now(),
            ]);
            $this->audit->record($actorId, 'student.premium_revoked', 'user', (string) $locked->id, [
                'grant_id' => (int) $grant->id,
                'reason' => $reason,
            ], $requestId);

            return ['id' => (int) $grant->id, 'status' => 'revoked', 'revoked_at' => now()];
        }, 3);
    }

    private function assertStudent(User $user): void
    {
        if ($user->roles()->exists()) {
            throw ValidationException::withMessages(['user' => 'Staff accounts cannot receive student premium grants.']);
        }
    }
}
