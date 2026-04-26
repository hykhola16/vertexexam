<?php

namespace App\Services\Admin;

use App\Models\User;
use App\Support\PlanType;
use Illuminate\Support\Collection;

class AdminAudienceResolver
{
    public function resolve(array $filters = [], array $selectedUserIds = []): Collection
    {
        $selectedUserIds = collect($selectedUserIds)->filter()->map(fn ($id) => (int) $id)->values();
        $planTypes = collect($filters['plan_types'] ?? [])->filter(fn ($value) => in_array($value, PlanType::all(), true))->values();
        $statuses = collect($filters['statuses'] ?? [])->filter(fn ($value) => in_array($value, ['active', 'inactive'], true))->values();

        if ($selectedUserIds->isEmpty() && $planTypes->isEmpty() && $statuses->isEmpty()) {
            return collect();
        }

        $query = User::query()->where('role', 'student');

        if ($planTypes->isNotEmpty()) {
            $query->whereIn('plan_type', $planTypes->all());
        }

        if ($statuses->isNotEmpty() && $statuses->count() === 1) {
            if ($statuses->contains('active')) {
                $query->where('status', 'active');
            } else {
                $query->where('status', '!=', 'active');
            }
        }

        $filtered = $query->orderBy('name')->get();

        if ($selectedUserIds->isEmpty()) {
            return $filtered->values();
        }

        $selected = User::query()
            ->where('role', 'student')
            ->whereIn('id', $selectedUserIds->all())
            ->orderBy('name')
            ->get();

        return $filtered
            ->concat($selected)
            ->unique('id')
            ->sortBy('name')
            ->values();
    }
}
