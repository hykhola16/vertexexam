<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuditController
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'action'=>['sometimes','string','max:150'],
            'entity_type'=>['sometimes','string','max:130'],
            'per_page'=>['sometimes','integer','min:1','max:100'],
        ]);
        $query = AuditLog::query()->orderByDesc('id');
        if (isset($filters['action'])) $query->where('action',$filters['action']);
        if (isset($filters['entity_type'])) $query->where('entity_type',$filters['entity_type']);
        return response()->json($query->paginate((int)($filters['per_page']??25)));
    }
}
