<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;

/**
 * Định dạng JSON chung mà frontend React đang dùng (frontend/src/services/api/apiTypes.ts):
 * { success: boolean, message: string, data: T }.
 */
final class ApiResponse
{
    public static function success(string $message, mixed $data = null, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }
}
