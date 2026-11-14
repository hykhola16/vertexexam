<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Services\SystemSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class SettingsController
{
    public function index(SystemSettings $settings): JsonResponse
    {
        return response()->json(['data'=>$settings->catalogue()]);
    }

    public function update(Request $request, SystemSettings $settings, string $namespace, string $key): JsonResponse
    {
        if ($namespace === 'cashfree') {
            return response()->json(['message'=>'Cashfree settings require the dedicated Integration Settings workflow.'],403);
        }
        $input = $request->validate([
            'value'=>['required','string','max:2048'],
            'expected_version'=>['required','integer','min:0'],
        ]);
        try {
            $row = $settings->write($namespace,$key,$input['value'],(int)$input['expected_version'],
                (int)$request->user()->id,(string)$request->attributes->get('request_id'));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message'=>$e->getMessage(),'code'=>'INVALID_SETTING'],422);
        }
        return response()->json(['data'=>$row]);
    }
}
